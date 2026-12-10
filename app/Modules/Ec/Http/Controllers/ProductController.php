<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        ], $rows, 'product', 'ec.product.show', 'ec.product.edit');
    }

    public function show(int $id): View
    {
        $product = $this->db()->table('products')->where('id', $id)->firstOrFail();
        $skus = $this->db()->table('product_skus')->where('product_id', $id)->get();
        $mappings = $this->db()->table('platform_sku_mappings')->whereIn('sku_id', $skus->pluck('id'))->get();

        return $this->resourceShow('商品详情：' . $product->name, [
            ['label' => 'SPU 编码', 'value' => $product->code],
            ['label' => '状态', 'value' => $product->status],
            ['label' => '单位', 'value' => $product->unit],
            ['label' => '描述', 'value' => $product->description ?: '—'],
        ], $skus, [
            ['key' => 'sku_code', 'label' => 'SKU'], ['key' => 'specs', 'label' => '规格'],
            ['key' => 'sale_price', 'label' => '售价'], ['key' => 'stock_qty', 'label' => '库存'],
        ], 'ec.product.listings');
    }

    public function edit(int $id): View
    {
        $product = $this->db()->table('products')->where('id', $id)->firstOrFail();
        $brands = $this->db()->table('brands')->get();
        $categories = $this->db()->table('categories')->get();
        return view('ec::product.edit', compact('product', 'brands', 'categories'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'brand_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
            'unit' => ['nullable', 'string', 'max:32'],
            'description' => ['nullable', 'string'],
            'status' => ['required', 'string', 'max:24'],
        ]);
        $this->db()->table('products')->where('id', $id)->update($data + ['updated_at' => now()]);
        return redirect()->route('ec.product.show', $id)->with('status', '商品主数据已更新');
    }

    public function listings(int $id): View
    {
        $product = $this->db()->table('products')->where('id', $id)->firstOrFail();
        $skus = $this->db()->table('product_skus')->where('product_id', $id)->get();
        $rows = $this->db()->table('platform_sku_mappings')
            ->join('shops', 'shops.id', '=', 'platform_sku_mappings.shop_id')
            ->whereIn('sku_id', $skus->pluck('id'))
            ->select('platform_sku_mappings.*', 'shops.name AS shop_name')
            ->get();

        return $this->resourceIndex('平台映射 / 上架记录：' . $product->name, [
            ['key' => 'shop_name', 'label' => '店铺'], ['key' => 'platform_sku', 'label' => '平台 SKU'],
            ['key' => 'publish_status', 'label' => '发布状态'], ['key' => 'sync_status', 'label' => '同步状态'],
            ['key' => 'published_at', 'label' => '发布时间'],
        ], $rows, 'product-listing');
    }
}
