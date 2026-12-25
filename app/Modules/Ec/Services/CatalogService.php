<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use Illuminate\Support\Facades\DB;

/**
 * 品牌 / 分类主数据：建档更新与审计。唯一性、存在性校验留在控制器。
 */
class CatalogService
{
    public function db()
    {
        return DB::connection('ec');
    }

    /**
     * 建档品牌，返回品牌 id。
     */
    public function createBrand(array $data): int
    {
        $id = $this->db()->table('brands')->insertGetId($data + [
            'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('brand.create', $data['name'], ['code' => $data['code']]);

        return $id;
    }

    /**
     * 更新品牌资料。
     */
    public function updateBrand(object $brand, array $data): void
    {
        $this->db()->table('brands')->where('id', $brand->id)->update($data + ['updated_at' => now()]);
        EcAuditLogger::log('brand.update', $brand->name, ['code' => $data['code']]);
    }

    /**
     * 建档分类，返回分类 id。
     */
    public function createCategory(array $data): int
    {
        $id = $this->db()->table('categories')->insertGetId($data + [
            'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('category.create', $data['name'], ['parent_id' => $data['parent_id'] ?? null]);

        return $id;
    }

    /**
     * 更新分类资料。
     */
    public function updateCategory(object $category, array $data): void
    {
        $this->db()->table('categories')->where('id', $category->id)->update($data + ['updated_at' => now()]);
        EcAuditLogger::log('category.update', $category->name, ['parent_id' => $data['parent_id'] ?? null]);
    }
}
