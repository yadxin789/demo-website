<?php

declare(strict_types=1);

namespace App\Modules\Ec\Adapters\Local;

use App\Modules\Ec\Contracts\OrderAdapter;
use Illuminate\Support\Facades\DB;

/**
 * 本地订单适配器：演示环境读取 EC 库内订单样例，不发起平台请求。
 */
class LocalOrderAdapter implements OrderAdapter
{
    public function fetchOrders(array $params = []): array
    {
        $query = DB::connection('ec')->table('platform_orders')
            ->join('shops', 'shops.id', '=', 'platform_orders.shop_id')
            ->select('platform_orders.*', 'shops.name AS shop_name')
            ->orderBy('platform_orders.id', 'desc')
            ->limit((int) ($params['limit'] ?? 50));

        if (! empty($params['shop_id'])) {
            $query->where('platform_orders.shop_id', $params['shop_id']);
        }

        return $query->get()->map(fn (object $row) => (array) $row)->all();
    }

    public function fetchOrderDetail(string $orderId): array
    {
        $order = DB::connection('ec')->table('platform_orders')
            ->where('order_no', $orderId)->orWhere('platform_order_no', $orderId)
            ->first();

        return $order ? (array) $order : ['not_found' => $orderId];
    }

    public function confirmOrder(string $orderId): array
    {
        return ['simulated' => true, 'order_no' => $orderId, 'action' => 'confirm', 'message' => '本地模拟：接单成功'];
    }

    public function cancelOrder(string $orderId, string $reason): array
    {
        return ['simulated' => true, 'order_no' => $orderId, 'reason' => $reason, 'message' => '本地模拟：订单已取消'];
    }

    public function getOrderStatusMap(): array
    {
        return DB::connection('ec')->table('platform_status_mappings')
            ->where('domain', 'order')->get()
            ->mapWithKeys(fn (object $row) => [$row->platform_status => $row->ec_status])
            ->all();
    }
}
