<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Services\CatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogController extends Controller
{
    // ---- 品牌 ----

    public function brands(): View
    {
        $rows = $this->db()->table('brands')
            ->leftJoin('products', 'products.brand_id', 'brands.id')
            ->select('brands.*', $this->db()->raw('COUNT(products.id) AS product_count'))
            ->groupBy('brands.id')->orderBy('brands.id')->paginate(10);

        return $this->resourceIndex('品牌列表', [
            ['key' => 'code', 'label' => '编码'], ['key' => 'name', 'label' => '品牌'],
            ['key' => 'product_count', 'label' => '商品数'], ['key' => 'status', 'label' => '状态'],
        ], $rows, 'brand', null, 'ec.brand.edit', [], 'ec.brand.create', '新建品牌');
    }

    public function brandCreate(): View
    {
        return view('ec::catalog.brand-form');
    }

    public function brandStore(Request $request): RedirectResponse
    {
        $data = $this->validatedBrand($request, null);
        app(CatalogService::class)->createBrand($data);

        return redirect()->route('ec.brand.index')->with('status', '品牌已创建');
    }

    public function brandEdit(int $id): View
    {
        $brand = $this->db()->table('brands')->where('id', $id)->firstOrFail();
        return view('ec::catalog.brand-form', compact('brand'));
    }

    public function brandUpdate(Request $request, int $id): RedirectResponse
    {
        $brand = $this->db()->table('brands')->where('id', $id)->firstOrFail();
        $data = $this->validatedBrand($request, $id);
        app(CatalogService::class)->updateBrand($brand, $data);

        return redirect()->route('ec.brand.index')->with('status', '品牌已更新');
    }

    // ---- 分类 ----

    public function categories(): View
    {
        $rows = $this->db()->table('categories')
            ->leftJoin('categories as parent', 'parent.id', '=', 'categories.parent_id')
            ->select('categories.*', 'parent.name AS parent_name')
            ->orderBy('categories.sort')->orderBy('categories.id')->paginate(10);

        return $this->resourceIndex('分类列表', [
            ['key' => 'name', 'label' => '分类'], ['key' => 'parent_name', 'label' => '上级分类'],
            ['key' => 'sort', 'label' => '排序'], ['key' => 'status', 'label' => '状态'],
        ], $rows, 'category', null, 'ec.category.edit', [], 'ec.category.create', '新建分类');
    }

    public function categoryCreate(): View
    {
        $parents = $this->db()->table('categories')->where('status', 'active')->orderBy('name')->get();
        return view('ec::catalog.category-form', compact('parents'));
    }

    public function categoryStore(Request $request): RedirectResponse
    {
        $data = $this->validatedCategory($request, null);
        app(CatalogService::class)->createCategory($data);

        return redirect()->route('ec.category.index')->with('status', '分类已创建');
    }

    public function categoryEdit(int $id): View
    {
        $category = $this->db()->table('categories')->where('id', $id)->firstOrFail();
        $parents = $this->db()->table('categories')->where('status', 'active')->where('id', '!=', $id)->orderBy('name')->get();
        return view('ec::catalog.category-form', compact('category', 'parents'));
    }

    public function categoryUpdate(Request $request, int $id): RedirectResponse
    {
        $category = $this->db()->table('categories')->where('id', $id)->firstOrFail();
        $data = $this->validatedCategory($request, $id);
        app(CatalogService::class)->updateCategory($category, $data);

        return redirect()->route('ec.category.index')->with('status', '分类已更新');
    }

    private function validatedBrand(Request $request, ?int $ignoreId): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:64', function ($attribute, $value, $fail) use ($ignoreId) {
                $exists = $this->db()->table('brands')->where('code', $value)
                    ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists();
                if ($exists) {
                    $fail('品牌编码已存在');
                }
            }],
            'name' => ['required', 'string', 'max:120'],
            'remark' => ['nullable', 'string'],
            'status' => ['required', 'string', 'in:active,disabled'],
        ]);
    }

    private function validatedCategory(Request $request, ?int $ignoreId): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', function ($attribute, $value, $fail) use ($ignoreId) {
                if (! $this->db()->table('categories')->where('id', $value)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
                    $fail('所选上级分类不存在');
                }
            }],
            'sort' => ['nullable', 'integer', 'min:0'],
            'status' => ['required', 'string', 'in:active,disabled'],
        ]);
    }
}
