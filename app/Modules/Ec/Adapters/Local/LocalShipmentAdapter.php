<?php

declare(strict_types=1);

namespace App\Modules\Ec\Adapters\Local;

use App\Modules\Ec\Contracts\ShipmentAdapter;
use Illuminate\Support\Facades\DB;

class LocalShipmentAdapter implements ShipmentAdapter
{
    public function pushShipment(array $orderData): array
    {
        return ['simulated' => true, 'action' => 'ship', 'tracking_no' => $orderData['tracking_no'] ?? null, 'message' => '本地模拟：发货信息已回传'];
    }

    public function fetchShipmentStatus(array $shipmentData): array
    {
        $row = DB::connection('ec')->table('fulfillment_orders')->where('tracking_no', $shipmentData['tracking_no'] ?? '')->first();

        return $row ? ['status' => $row->status, 'carrier' => $row->logistics_company, 'tracks' => []] : ['status' => 'unknown', 'tracks' => []];
    }

    public function getSupportedCarriers(): array
    {
        return ['演示顺丰', '演示中通', '演示圆通', '演示京东物流'];
    }

    public function getSupportedShipmentMethods(): array
    {
        return ['标准快递', '次日达', '经济快递'];
    }
}
