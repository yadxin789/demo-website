<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Services\OrderService;
use App\Modules\Ec\Services\Platform\PlatformGateway;
use App\Modules\Ec\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $rows = $this->orderQuery($request)->orderBy('platform_orders.id', 'desc')->paginate(10)->appends($request->query());
        return $this->resourceIndex('订单列表', $this->orderColumns(), $rows, 'order', 'ec.order.show', filterPartial: 'ec::partials.filters', filterData: $this->orderFilterData());
    }

    public function exceptions(Request $request): View
    {
        $rows = $this->orderQuery($request)->where('platform_orders.exception_flag', true)->orderBy('platform_orders.id', 'desc')->paginate(10)->appends($request->query());
        return $this->resourceIndex('异常订单', $this->orderColumns(), $rows, 'order-exception', 'ec.order.show', filterPartial: 'ec::partials.filters', filterData: $this->orderFilterData());
    }

    public function show(int $id): View
    {
        $order = $this->orderQuery(request())->where('platform_orders.id', $id)->firstOrFail();
        $items = $this->db()->table('order_items')->where('order_id', $id)->get();
        $address = $this->db()->table('order_addresses')->where('order_id', $id)->first();
        $payment = $this->db()->table('order_payments')->where('order_id', $id)->first();
        $logs = $this->db()->table('order_status_logs')->where('order_id', $id)->orderBy('id')->get();
        $fulfillment = $this->db()->table('fulfillment_orders')->where('order_id', $id)->first();
        $discounts = $this->db()->table('order_discounts')->where('order_id', $id)->get();
        $warehouses = $this->db()->table('warehouses')->where('status', 'active')->orderBy('id')->get();
        $canShip = in_array($order->order_status, ['paid'], true);
        $canOperate = (bool) auth('ec')->user()?->can('order.ship');
        $canPromote = (bool) auth('ec')->user()?->can('promotion.manage');

        $tracks = [];
        if ($fulfillment && $fulfillment->tracking_no) {
            $result = app(PlatformGateway::class)->call(
                'shipment', 'fetchShipmentStatus',
                [['tracking_no' => $fulfillment->tracking_no]],
                ['shop_id' => $order->shop_id, 'direction' => 'pull']
            );
            $tracks = $result['ok'] ? ($result['data']['tracks'] ?? []) : [];
        }

        return view('ec::order.show', compact('order', 'items', 'address', 'payment', 'logs', 'fulfillment', 'warehouses', 'canShip', 'canOperate', 'canPromote', 'tracks', 'discounts'));
    }

    public function fulfillment(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', function ($attribute, $value, $fail) {
                if (! $this->db()->table('warehouses')->where('id', $value)->where('status', 'active')->exists()) {
                    $fail('所选仓库不存在或已停用');
                }
            }],
            'logistics_company' => ['required', 'string', 'max:120'],
            'tracking_no' => ['required', 'string', 'max:120'],
        ]);

        $order = TenantContext::scopeQuery($this->db()->table('platform_orders'), 'platform_orders')->where('id', $id)->firstOrFail();
        app(OrderService::class)->ship($order, $data, auth('ec')->id());

        return redirect()->route('ec.order.show', $id)->with('status', '履约发货已提交，库存已扣减并写入出库流水');
    }

    public function toggleException(Request $request, int $id): RedirectResponse
    {
        $order = TenantContext::scopeQuery($this->db()->table('platform_orders'), 'platform_orders')->where('id', $id)->firstOrFail();
        $flag = app(OrderService::class)->toggleException($order);

        return back()->with('status', $flag ? '已标记为异常订单' : '已取消异常标记');
    }

    public function pay(int $id): RedirectResponse
    {
        $order = TenantContext::scopeQuery($this->db()->table('platform_orders'), 'platform_orders')->where('id', $id)->firstOrFail();
        app(OrderService::class)->pay($order, auth('ec')->id());

        return redirect()->route('ec.order.show', $id)->with('status', '付款已确认，订单进入待发货');
    }

    public function cancel(Request $request, int $id): RedirectResponse
    {
        $order = TenantContext::scopeQuery($this->db()->table('platform_orders'), 'platform_orders')->where('id', $id)->firstOrFail();
        app(OrderService::class)->cancel($order, auth('ec')->id());

        return redirect()->route('ec.order.show', $id)->with('status', '订单已取消，预留库存已释放');
    }

    public function addNote(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'note' => ['required', 'string', 'max:500'],
        ]);
        app(OrderService::class)->addNote($id, $data['note'], auth('ec')->id());

        return redirect()->route('ec.order.show', $id)->with('status', '备注已保存');
    }

    private function orderFilterData(): array
    {
        return [
            'filterShops' => TenantContext::scopeQuery($this->db()->table('shops'), 'shops')->orderBy('id')->get(['id', 'name']),
            'filterStatuses' => [
                'pending_payment' => '待付款', 'paid' => '待发货', 'shipped' => '已发货',
                'completed' => '已完成', 'cancelled' => '已取消',
            ],
            'filterKeywordLabel' => '订单号 / 买家',
            'filterDateRange' => true,
        ];
    }

    private function orderQuery(Request $request)
    {
        $query = TenantContext::scopeQuery($this->db()->table('platform_orders'), 'platform_orders')
            ->join('shops', 'shops.id', '=', 'platform_orders.shop_id')
            ->select('platform_orders.*', 'shops.name AS shop_name');

        if ($shopId = $request->query('shop_id')) {
            $query->where('platform_orders.shop_id', (int) $shopId);
        }
        if ($status = $request->query('status')) {
            $query->where('platform_orders.order_status', $status);
        }
        if ($keyword = trim((string) $request->query('keyword', ''))) {
            $query->where(function ($q) use ($keyword) {
                $q->where('platform_orders.order_no', 'like', "%{$keyword}%")
                    ->orWhere('platform_orders.buyer_nick', 'like', "%{$keyword}%");
            });
        }
        if ($start = $request->query('date_start')) {
            $query->whereDate('platform_orders.ordered_at', '>=', $start);
        }
        if ($end = $request->query('date_end')) {
            $query->whereDate('platform_orders.ordered_at', '<=', $end);
        }

        return $query;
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
