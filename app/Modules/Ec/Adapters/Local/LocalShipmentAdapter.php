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

        if (! $row) {
            return ['status' => 'unknown', 'waybill' => null, 'tracks' => []];
        }

        $tracks = [];
        if ($row->picked_at) {
            $tracks[] = ['time' => (string) $row->picked_at, 'description' => '仓库已完成拣货'];
        }
        if ($row->checked_at) {
            $tracks[] = ['time' => (string) $row->checked_at, 'description' => '复核通过，待打包'];
        }
        if ($row->packed_at) {
            $tracks[] = ['time' => (string) $row->packed_at, 'description' => '包裹已打包称重'];
        }
        if ($row->shipped_at) {
            $tracks[] = ['time' => (string) $row->shipped_at, 'description' => ($row->logistics_company ?: '物流') . ' 已揽收，运输途中'];
        }
        if ($row->status === 'completed') {
            $tracks[] = ['time' => (string) ($row->shipped_at ?? now()), 'description' => '已签收，订单完成'];
        }

        return [
            'status' => $row->status,
            'carrier' => $row->logistics_company,
            'waybill' => $row->tracking_no,
            'tracks' => $tracks,
        ];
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
