<?php

declare(strict_types=1);

namespace App\Modules\Ec\Contracts;

interface InventoryAdapter
{
    /** 向平台回传库存。 */
    public function pushInventory(array $goodsData): array;

    /** 拉取平台侧库存。 */
    public function fetchRemoteInventory(array $params = []): array;

    /** 库存同步能力声明。 */
    public function getInventoryCapabilities(): array;
}
