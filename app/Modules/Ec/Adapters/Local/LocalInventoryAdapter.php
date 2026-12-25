<?php

declare(strict_types=1);

namespace App\Modules\Ec\Adapters\Local;

use App\Modules\Ec\Contracts\InventoryAdapter;
use Illuminate\Support\Facades\DB;

class LocalInventoryAdapter implements InventoryAdapter
{
    public function pushInventory(array $goodsData): array
    {
        return ['simulated' => true, 'action' => 'push', 'message' => '本地模拟：库存已回传平台', 'items' => count($goodsData['items'] ?? [])];
    }

    public function fetchRemoteInventory(array $params = []): array
    {
        return DB::connection('ec')->table('inventories')->limit(50)
            ->get()->map(fn (object $row) => (array) $row)->all();
    }

    public function getInventoryCapabilities(): array
    {
        return ['push' => true, 'pull' => true, 'batch' => false, 'location' => true];
    }
}
