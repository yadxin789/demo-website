<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Models\Brand;
use App\Modules\Ec\Models\Category;
use App\Modules\Ec\Services\ProductService;
use App\Modules\Ec\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $query = TenantContext::scopeQuery($this->db()->table('products'), 'products')
            ->leftJoin('brands', 'brands.id', '=', 'products.brand_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->select('products.*', 'brands.name AS brand_name', 'categories.name AS category_name');

        if ($status = $request->query('status')) {
            $query->where('products.status', $status);
        }
        if ($keyword = trim((string) $request->query('keyword', ''))) {
            $query->where(function ($q) use ($keyword) {
                $q->where('products.name', 'like', "%{$keyword}%")
                    ->orWhere('products.code', 'like', "%{$keyword}%");
            });
        }

        $rows = $query->orderBy('products.id')->paginate(10)->appends($request->query());

        return $this->resourceIndex('商品列表', [
            ['key' => 'code', 'label' => 'SPU 编码'], ['key' => 'name', 'label' => '商品'],
            ['key' => 'brand_name', 'label' => '品牌'], ['key' => 'category_name', 'label' => '分类'],
            ['key' => 'status', 'label' => '状态'],
        ], $rows, 'product', 'ec.product.show', 'ec.product.edit', [], 'ec.product.create', '新建商品',
            filterPartial: 'ec::partials.filters',
            filterData: [
                'filterStatuses' => ['draft' => '草稿', 'listed' => '已上架', 'offline' => '已下架'],
                'filterKeywordLabel' => '商品名称 / 编码',
                'filterDateRange' => false,
            ]);
    }

    public function create(): View
    {
        [$brands, $categories] = $this->catalog();
        return view('ec::product.create', compact('brands', 'categories'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedProduct($request, null);
        $productId = app(ProductService::class)->createProduct(
            $data, $request->file('main_image'), TenantContext::currentId()
        );

        return redirect()->route('ec.product.show', $productId)->with('status', '商品已创建，可继续补充 SKU 与图片');
    }

    public function show(int $id): View
    {
        $product = TenantContext::scopeQuery($this->db()->table('products'), 'products')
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
        $product = TenantContext::scopeQuery($this->db()->table('products'), 'products')->where('id', $id)->firstOrFail();
        [$brands, $categories] = $this->catalog();
        return view('ec::product.edit', compact('product', 'brands', 'categories'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $product = TenantContext::scopeQuery($this->db()->table('products'), 'products')->where('id', $id)->firstOrFail();
        $data = $this->validatedProduct($request, $id);

        app(ProductService::class)->updateProduct($product, $data, $request->file('main_image'));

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

        app(ProductService::class)->createSku($product, $data);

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
        app(ProductService::class)->updateSku($id, $sku, $data);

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

        $ok = app(ProductService::class)->createMapping($product->id, $sku, $data);
        if (! $ok) {
            return redirect()->route('ec.product.listings', $id)->with('error', '该 SKU 在所选店铺已存在映射');
        }

        return redirect()->route('ec.product.listings', $id)->with('status', '映射已建立，可执行上架');
    }

    public function mappingPublish(int $id, Request $request): RedirectResponse
    {
        $mapping = $this->db()->table('platform_sku_mappings')->where('id', $id)->firstOrFail();
        $target = app(ProductService::class)->publishMapping($mapping, (string) $request->input('action'));

        return back()->with('status', $target === 'listed' ? '已上架到店铺' : '已下架');
    }

    public function imagesStore(Request $request, int $id): RedirectResponse
    {
        $product = $this->db()->table('products')->where('id', $id)->firstOrFail();
        $request->validate([
            'images' => ['required', 'array', 'min:1'],
            'images.*' => ['image', 'mimes:jpeg,jpg,png,gif,svg', 'max:2048'],
        ]);

        app(ProductService::class)->uploadImages($id, $request->file('images'));

        return back()->with('status', '商品图片已上传');
    }

    public function imageMain(int $id, int $image): RedirectResponse
    {
        $target = $this->db()->table('product_images')->where('id', $image)->where('product_id', $id)->firstOrFail();
        app(ProductService::class)->setMainImage($id, $target);

        return back()->with('status', '已设为主图');
    }

    public function imageDestroy(int $id, int $image): RedirectResponse
    {
        $target = $this->db()->table('product_images')->where('id', $image)->where('product_id', $id)->firstOrFail();
        app(ProductService::class)->deleteImage($id, $target);

        return back()->with('status', '图片已删除');
    }

    private function catalog(): array
    {
        return [
            Brand::orderBy('id')->get(),
            Category::orderBy('sort')->get(),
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
}
