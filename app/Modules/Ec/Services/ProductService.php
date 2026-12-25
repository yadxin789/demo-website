<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * 商品 / SKU / 店铺映射规则：主数据写入、SKU 规格编码、映射唯一性与上下架状态流转、图片主图一致性。
 * 列表与筛选查询留在控制器；本类只承载写规则与一致性维护。
 */
class ProductService
{
    public function db()
    {
        return DB::connection('ec');
    }

    /**
     * 新建商品，返回商品 id。
     */
    public function createProduct(array $data, ?UploadedFile $mainImage, int $tenantId): int
    {
        $productId = $this->db()->table('products')->insertGetId($data + [
            'tenant_id' => $tenantId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        if ($mainImage) {
            $this->saveMainImage($mainImage, $productId);
        }
        EcAuditLogger::log('product.create', $data['name'], ['code' => $data['code']]);

        return $productId;
    }

    /**
     * 更新商品主数据。
     */
    public function updateProduct(object $product, array $data, ?UploadedFile $mainImage): void
    {
        $this->db()->table('products')->where('id', $product->id)->update($data + ['updated_at' => now()]);
        if ($mainImage) {
            $this->saveMainImage($mainImage, $product->id);
        }
        EcAuditLogger::log('product.update', $product->name, ['code' => $product->code]);
    }

    /**
     * 新建 SKU，规格文本编码为 {label: ...} JSON。
     */
    public function createSku(object $product, array $data): void
    {
        $data['specs'] = $data['specs'] ? json_encode(['label' => $data['specs']], JSON_UNESCAPED_UNICODE) : null;
        $this->db()->table('product_skus')->insert($data + [
            'product_id' => $product->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('product.sku.create', $product->name, ['sku_code' => $data['sku_code']]);
    }

    /**
     * 更新 SKU。
     */
    public function updateSku(int $productId, int $skuId, array $data): void
    {
        $data['specs'] = $data['specs'] ? json_encode(['label' => $data['specs']], JSON_UNESCAPED_UNICODE) : null;
        $this->db()->table('product_skus')->where('id', $skuId)->where('product_id', $productId)
            ->update($data + ['updated_at' => now()]);
        EcAuditLogger::log('product.sku.update', (string) $productId, ['sku_id' => $skuId]);
    }

    /**
     * 建立 SKU-店铺映射；重复映射返回 false。
     */
    public function createMapping(int $productId, object $sku, array $data): bool
    {
        $exists = $this->db()->table('platform_sku_mappings')
            ->where('sku_id', $sku->id)->where('shop_id', $data['shop_id'])->exists();
        if ($exists) {
            return false;
        }
        $this->db()->table('platform_sku_mappings')->insert($data + [
            'publish_status' => 'draft', 'sync_status' => 'pending',
            'fail_reason' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('listing.create', (string) $productId, ['sku_id' => $sku->id, 'shop_id' => $data['shop_id']]);

        return true;
    }

    /**
     * 映射上下架：返回目标状态。
     */
    public function publishMapping(object $mapping, string $action): string
    {
        $target = $action === 'offline' ? 'offline' : 'listed';
        $this->db()->table('platform_sku_mappings')->where('id', $mapping->id)->update([
            'publish_status' => $target,
            'published_at' => $target === 'listed' ? now() : null,
            'sync_status' => 'success',
            'updated_at' => now(),
        ]);
        EcAuditLogger::log('listing.publish', (string) $mapping->id, ['status' => $target]);

        return $target;
    }

    /**
     * 批量上传商品图片；首张自动成为主图并回写商品主图。
     *
     * @param  array<int, UploadedFile>  $files
     */
    public function uploadImages(int $productId, array $files): void
    {
        $existing = $this->db()->table('product_images')->where('product_id', $productId)->get();
        $sort = (int) $existing->max('sort');
        $isFirst = $existing->isEmpty();
        $firstPath = null;

        foreach ($files as $file) {
            $name = 'ec-p' . $productId . '-' . time() . '-' . $sort . '.' . strtolower($file->getClientOriginalExtension());
            $file->storeAs('ec-products', $name, 'public');
            $path = 'ec-products/' . $name;
            $this->db()->table('product_images')->insert([
                'product_id' => $productId, 'sku_id' => null, 'path' => $path,
                'sort' => $sort, 'is_main' => $isFirst && $sort === 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $firstPath ??= $path;
            $sort++;
        }

        if ($isFirst && $firstPath) {
            $this->db()->table('products')->where('id', $productId)->update(['main_image' => $firstPath, 'updated_at' => now()]);
        }
        EcAuditLogger::log('product.image.upload', (string) $productId, ['count' => count($files)]);
    }

    /**
     * 设置主图并回写商品主图。
     */
    public function setMainImage(int $productId, object $image): void
    {
        $this->db()->table('product_images')->where('product_id', $productId)->update(['is_main' => false, 'updated_at' => now()]);
        $this->db()->table('product_images')->where('id', $image->id)->update(['is_main' => true, 'updated_at' => now()]);
        $this->db()->table('products')->where('id', $productId)->update(['main_image' => $image->path, 'updated_at' => now()]);
        EcAuditLogger::log('product.image.main', (string) $productId, ['image_id' => $image->id]);
    }

    /**
     * 删除图片；剩余图片自动补一张主图，无图则清空主图。
     */
    public function deleteImage(int $productId, object $image): void
    {
        if (Storage::disk('public')->exists($image->path)) {
            Storage::disk('public')->delete($image->path);
        }
        $this->db()->table('product_images')->where('id', $image->id)->delete();

        $remaining = $this->db()->table('product_images')->where('product_id', $productId)->orderBy('sort')->get();
        if ($remaining->isNotEmpty()) {
            $promote = $remaining->first();
            $this->db()->table('product_images')->where('id', $promote->id)->update(['is_main' => true, 'updated_at' => now()]);
            $this->db()->table('products')->where('id', $productId)->update(['main_image' => $promote->path, 'updated_at' => now()]);
        } else {
            $this->db()->table('products')->where('id', $productId)->update(['main_image' => null, 'updated_at' => now()]);
        }
        EcAuditLogger::log('product.image.delete', (string) $productId, ['image_id' => $image->id]);
    }

    private function saveMainImage(UploadedFile $file, int $productId): void
    {
        $name = 'ec-p' . $productId . '-' . time() . '.' . strtolower($file->getClientOriginalExtension());
        $file->storeAs('ec-products', $name, 'public');
        $path = 'ec-products/' . $name;

        $this->db()->table('product_images')->insert([
            'product_id' => $productId, 'sku_id' => null, 'path' => $path,
            'sort' => 0, 'is_main' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->db()->table('products')->where('id', $productId)->update(['main_image' => $path, 'updated_at' => now()]);
    }
}
