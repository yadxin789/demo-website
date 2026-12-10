<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(): View
    {
        $rows = $this->orderQuery()->orderBy('platform_orders.id', 'desc')->paginate(10);
        return $this->resourceIndex('订单列表', $this->orderColumns(), $rows, 'order', 'ec.order.show');
    }

    public function exceptions(): View
    {
        $rows = $this->orderQuery()->where('platform_orders.exception_flag', true)->orderBy('platform_orders.id', 'desc')->paginate(10);
        return $this->resourceIndex('异常订单', $this->orderColumns(), $rows, 'order-exception', 'ec.order.show');
    }

    public function show(int $id): View
    {
        $order = $this->orderQuery()->where('platform_orders.id', $id)->firstOrFail();
        $items = $this->db()->table('order_items')->where('order_id', $id)->get();
        $address = $this->db()->table('order_addresses')->where('order_id', $id)->first();
        $payment = $this->db()->table('order_payments')->where('order_id', $id)->first();
        $logs = $this->db()->table('order_status_logs')->where('order_id', $id)->orderBy('id')->get();
        $fulfillment = $this->db()->table('fulfillment_orders')->where('order_id', $id)->first();

        return $this->resourceShow('订单详情：' . $order->order_no, [
            ['label' => '平台单号', 'value' => $order->platform_order_no],
            ['label' => '店铺', 'value' => $order->shop_name],
            ['label' => '买家', 'value' => $order->buyer_nick],
            ['label' => '实付金额', 'value' => (string) $order->paid_amount],
            ['label' => '订单状态', 'value' => $order->order_status],
            ['label' => '支付状态', 'value' => $order->payment_status],
            ['label' => '收货地址', 'value' => $address ? trim($address->province . $address->city . $address->district . $address->address) : '—'],
            ['label' => '支付渠道', 'value' => $payment?->channel ?? '—'],
            ['label' => '履约状态', 'value' => $fulfillment?->status ?? '未生成履约单'],
            ['label' => '物流单号', 'value' => $fulfillment?->tracking_no ?: '—'],
        ], $items, [
            ['key' => 'title', 'label' => '商品'], ['key' => 'quantity', 'label' => '数量'],
            ['key' => 'price', 'label' => '成交价'], ['key' => 'subtotal', 'label' => '小计'],
        ]);
    }

    public function fulfillment(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer'],
            'logistics_company' => ['required', 'string', 'max:120'],
            'tracking_no' => ['required', 'string', 'max:120'],
        ]);

        DB::connection('ec')->transaction(function () use ($id, $data, $request) {
            $userId = auth('ec')->id();
            $this->db()->table('fulfillment_orders')->updateOrInsert(
                ['order_id' => $id],
                [
                    'warehouse_id' => $data['warehouse_id'], 'status' => 'shipped',
                    'shipped_by' => $userId, 'shipped_at' => now(),
                    'logistics_company' => $data['logistics_company'], 'tracking_no' => $data['tracking_no'],
                    'remark' => '演示发货', 'updated_at' => now(),
                ]
            );
            $this->db()->table('platform_orders')->where('id', $id)->update([
                'order_status' => 'shipped', 'shipped_at' => now(), 'updated_at' => now(),
            ]);
            $this->db()->table('order_status_logs')->insert([
                'order_id' => $id, 'status' => 'shipped', 'action_type' => 'ship', 'user_id' => $userId,
                'remark' => $data['logistics_company'] . ' ' . $data['tracking_no'], 'created_at' => now(),
            ]);
        });

        return redirect()->route('ec.order.show', $id)->with('status', '履约发货已提交');
    }

    private function orderQuery()
    {
        return $this->db()->table('platform_orders')
            ->join('shops', 'shops.id', '=', 'platform_orders.shop_id')
            ->select('platform_orders.*', 'shops.name AS shop_name');
    }

    private function orderColumns(): array
    {
        return [
            ['key' => 'order_no', 'label' => '订单号'], ['key' => 'shop_name', 'label' => '店铺'],
            ['key' => 'buyer_nick', 'label' => '买家'], ['key' => 'paid_amount', 'label' => '实付'],
            ['key' => 'order_status', 'label' => '状态'], ['key' => 'ordered_at', 'label' => '下单时间'],
        ];
    }
}
