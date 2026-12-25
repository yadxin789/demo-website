<?php

declare(strict_types=1);

namespace App\Modules\Ec\Adapters\Local;

use App\Modules\Ec\Contracts\ProductAdapter;
use Illuminate\Support\Facades\DB;

/**
 * 本地商品适配器：读取 SPU/SKU/映射样例；推送/改价/改库存为本地模拟回执。
 */
class LocalProductAdapter implements ProductAdapter
{
    public function fetchProducts(array $params = []): array
    {
        return DB::connection('ec')->table('products')->orderBy('id')->limit(50)
            ->get()->map(fn (object $row) => (array) $row)->all();
    }

    public function publishProduct(array $productData): array
    {
        return ['simulated' => true, 'action' => 'publish', 'sku_code' => $productData['sku_code'] ?? null, 'message' => '本地模拟：商品已推送待发布'];
    }

    public function updateProductPrice(array $priceData): array
    {
        return ['simulated' => true, 'action' => 'price', 'sku_code' => $priceData['sku_code'] ?? null, 'message' => '本地模拟：价格已更新'];
    }

    public function updateProductInventory(array $inventoryData): array
    {
        return ['simulated' => true, 'action' => 'inventory', 'sku_code' => $inventoryData['sku_code'] ?? null, 'message' => '本地模拟：库存已同步'];
    }

    public function getProductCategories(): array
    {
        return DB::connection('ec')->table('categories')->orderBy('sort')->get()
            ->map(fn (object $row) => (array) $row)->all();
    }
}
