<?php

declare(strict_types=1);

namespace App\Modules\Ec\Contracts;

interface ProductAdapter
{
    /** 拉取平台商品列表。 */
    public function fetchProducts(array $params = []): array;

    /** 推送/发布商品到平台。 */
    public function publishProduct(array $productData): array;

    /** 更新平台商品价格。 */
    public function updateProductPrice(array $priceData): array;

    /** 更新平台商品库存。 */
    public function updateProductInventory(array $inventoryData): array;

    /** 平台商品类目。 */
    public function getProductCategories(): array;
}
