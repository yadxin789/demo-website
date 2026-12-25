<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Services\EcAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(): View
    {
        $rows = $this->db()->table('products')
            ->leftJoin('brands', 'brands.id', '=', 'products.brand_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->select('products.*', 'brands.name AS brand_name', 'categories.name AS category_name')
            ->orderBy('products.id')->paginate(10);

        return $this->resourceIndex('商品列表', [
            ['key' => 'code', 'label' => 'SPU 编码'], ['key' => 'name', 'label' => '商品'],
            ['key' => 'brand_name', 'label' => '品牌'], ['key' => 'category_name', 'label' => '分类'],
            ['key' => 'status', 'label' => '状态'],
        ], $rows, 'product', 'ec.product.show', 'ec.product.edit', [], 'ec.product.create', '新建商品');
    }

    public function create(): View
    {
        [$brands, $categories] = $this->catalog();
        return view('ec::product.create', compact('brands', 'categories'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedProduct($request, null);

        $productId = $this->db()->table('products')->insertGetId($data + [
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->storeMainImage($request, $productId);
        EcAuditLogger::log('product.create', $data['name'], ['code' => $data['code']]);

        return redirect()->route('ec.product.show', $productId)->with('status', '商品已创建，可继续补充 SKU 与图片');
    }

    public function show(int $id): View
    {
        $product = $this->db()->table('products')
            ->leftJoin('brands', 'brands.id', '=', 'products.brand_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->select('products.*', 'brands.name AS brand_name', 'categories.name AS category_name')
            ->where('products.id', $id)->firstOrFail();
        $skus = $this->db()->table('product_skus')->where('product_id', $id)->get();
        $skus->transform(function ($sku) {
            $spec = $sku->specs ? json_decode($sku->specs, true) : [];
            $sku->specs_label = is_array($spec) && isset($spec['label']) ? $spec['label'] : ($spec ?: '—');
            return $sku;
        });
        $images = $this->db()->table('product_images')->where('product_id', $id)->orderBy('sort')->get();

        return view('ec::product.show', compact('product', 'skus', 'images'));
    }

    public function edit(int $id): View
    {
        $product = $this->db()->table('products')->where('id', $id)->firstOrFail();
        [$brands, $categories] = $this->catalog();
        return view('ec::product.edit', compact('product', 'brands', 'categories'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $product = $this->db()->table('products')->where('id', $id)->firstOrFail();
        $data = $this->validatedProduct($request, $id);

        $this->db()->table('products')->where('id', $id)->update($data + ['updated_at' => now()]);
        $this->storeMainImage($request, $id);
        EcAuditLogger::log('product.update', $product->name, ['code' => $product->code]);

        return redirect()->route('ec.product.show', $id)->with('status', '商品主数据已更新');
    }

    public function skuCreate(int $id): View
    {
        $product = $this->db()->table('products')->where('id', $id)->firstOrFail();
        return view('ec::product.sku-form', compact('product'));
    }

    public function skuStore(Request $request, int $id): RedirectResponse
    {
        $product = $this->db()->table('products')->where('id', $id)->firstOrFail();
        $data = $this->validatedSku($request, null);
        $data['specs'] = $data['specs'] ? json_encode(['label' => $data['specs']], JSON_UNESCAPED_UNICODE) : null;

        $this->db()->table('product_skus')->insert($data + [
            'product_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('product.sku.create', $product->name, ['sku_code' => $data['sku_code']]);

        return redirect()->route('ec.product.show', $id)->with('status', 'SKU 已添加');
    }

    public function skuEdit(int $id, int $sku): View
    {
        $product = $this->db()->table('products')->where('id', $id)->firstOrFail();
        $sku = $this->db()->table('product_skus')->where('id', $sku)->where('product_id', $id)->firstOrFail();
        return view('ec::product.sku-form', compact('product', 'sku'));
    }

    public function skuUpdate(Request $request, int $id, int $sku): RedirectResponse
    {
        $data = $this->validatedSku($request, $sku);
        $data['specs'] = $data['specs'] ? json_encode(['label' => $data['specs']], JSON_UNESCAPED_UNICODE) : null;
        $this->db()->table('product_skus')->where('id', $sku)->where('product_id', $id)->update($data + ['updated_at' => now()]);
        EcAuditLogger::log('product.sku.update', (string) $id, ['sku_id' => $sku]);

        return redirect()->route('ec.product.show', $id)->with('status', 'SKU 已更新');
    }

    public function listings(int $id): View
    {
        $product = $this->db()->table('products')->where('id', $id)->firstOrFail();
        $skus = $this->db()->table('product_skus')->where('product_id', $id)->get();
        $shops = $this->db()->table('shops')->where('status', '!=', 'closed')->get();
        $rows = $this->db()->table('platform_sku_mappings')
            ->join('shops', 'shops.id', '=', 'platform_sku_mappings.shop_id')
            ->join('product_skus', 'product_skus.id', '=', 'platform_sku_mappings.sku_id')
            ->whereIn('platform_sku_mappings.sku_id', $skus->pluck('id'))
            ->select('platform_sku_mappings.*', 'shops.name AS shop_name', 'product_skus.sku_code')
            ->get();

        return view('ec::product.listings', compact('product', 'skus', 'shops', 'rows'));
    }

    public function mappingStore(Request $request, int $id): RedirectResponse
    {
        $product = $this->db()->table('products')->where('id', $id)->firstOrFail();
        $data = $request->validate([
            'sku_id' => ['required', 'integer'],
            'shop_id' => ['required', 'integer', function ($attribute, $value, $fail) {
                if (! $this->db()->table('shops')->where('id', $value)->exists()) {
                    $fail('所选店铺不存在');
                }
            }],
            'platform_sku' => ['nullable', 'string', 'max:120'],
            'platform_product_no' => ['nullable', 'string', 'max:120'],
            'platform_url' => ['nullable', 'string', 'max:255'],
        ]);

        $sku = $this->db()->table('product_skus')->where('id', $data['sku_id'])->where('product_id', $id)->firstOrFail();

        $exists = $this->db()->table('platform_sku_mappings')
            ->where('sku_id', $sku->id)->where('shop_id', $data['shop_id'])->exists();
        if ($exists) {
            return redirect()->route('ec.product.listings', $id)->with('error', '该 SKU 在所选店铺已存在映射');
        }

        $this->db()->table('platform_sku_mappings')->insert($data + [
            'publish_status' => 'draft', 'sync_status' => 'pending',
            'fail_reason' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('listing.create', $product->name, ['sku_id' => $sku->id, 'shop_id' => $data['shop_id']]);

        return redirect()->route('ec.product.listings', $id)->with('status', '映射已建立，可执行上架');
    }

    public function mappingPublish(int $id, Request $request): RedirectResponse
    {
        $mapping = $this->db()->table('platform_sku_mappings')->where('id', $id)->firstOrFail();
        $target = $request->input('action') === 'offline' ? 'offline' : 'listed';

        $this->db()->table('platform_sku_mappings')->where('id', $id)->update([
            'publish_status' => $target,
            'published_at' => $target === 'listed' ? now() : null,
            'sync_status' => 'success',
            'updated_at' => now(),
        ]);
        EcAuditLogger::log('listing.publish', (string) $id, ['status' => $target]);

        return back()->with('status', $target === 'listed' ? '已上架到店铺' : '已下架');
    }

    private function catalog(): array
    {
        return [
            $this->db()->table('brands')->orderBy('id')->get(),
            $this->db()->table('categories')->orderBy('sort')->get(),
        ];
    }

    private function validatedProduct(Request $request, ?int $ignoreId): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:64', function ($attribute, $value, $fail) use ($ignoreId) {
                $exists = $this->db()->table('products')->where('code', $value)
                    ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists();
                if ($exists) {
                    $fail('SPU 编码已存在');
                }
            }],
            'name' => ['required', 'string', 'max:180'],
            'brand_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
            'unit' => ['nullable', 'string', 'max:32'],
            'weight' => ['nullable', 'numeric', 'min:0'],
            'volume' => ['nullable', 'numeric', 'min:0'],
            'description' => ['nullable', 'string'],
            'status' => ['required', 'string', 'in:draft,listed,offline'],
            'main_image' => ['nullable', 'image', 'mimes:jpeg,jpg,png,gif,svg', 'max:2048'],
        ]);
    }

    private function validatedSku(Request $request, ?int $ignoreId): array
    {
        return $request->validate([
            'sku_code' => ['required', 'string', 'max:64', function ($attribute, $value, $fail) use ($ignoreId) {
                $exists = $this->db()->table('product_skus')->where('sku_code', $value)
                    ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists();
                if ($exists) {
                    $fail('SKU 编码已存在');
                }
            }],
            'barcode' => ['nullable', 'string', 'max:64'],
            'specs' => ['nullable', 'string', 'max:255'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'sale_price' => ['nullable', 'numeric', 'min:0'],
            'weight' => ['nullable', 'numeric', 'min:0'],
            'status' => ['required', 'string', 'in:active,disabled'],
            'stock_qty' => ['nullable', 'integer', 'min:0'],
        ]);
    }

    private function storeMainImage(Request $request, int $productId): void
    {
        if (! $request->hasFile('main_image')) {
            return;
        }

        $file = $request->file('main_image');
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
