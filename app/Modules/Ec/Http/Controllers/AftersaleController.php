<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Services\AftersaleService;
use App\Modules\Ec\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AftersaleController extends Controller
{
    public function index(Request $request): View
    {
        $query = TenantContext::scopeQuery(
            $this->db()->table('after_sales')->join('platform_orders', 'platform_orders.id', '=', 'after_sales.order_id'),
            'after_sales'
        )
            ->select('after_sales.*', 'platform_orders.order_no');

        if ($status = $request->query('status')) {
            $query->where('after_sales.status', $status);
        }
        if ($keyword = trim((string) $request->query('keyword', ''))) {
            $query->where(function ($q) use ($keyword) {
                $q->where('after_sales.code', 'like', "%{$keyword}%")
                    ->orWhere('platform_orders.order_no', 'like', "%{$keyword}%");
            });
        }

        $rows = $query->orderBy('after_sales.id', 'desc')->paginate(10)->appends($request->query());

        return $this->resourceIndex('售后列表', [
            ['key' => 'code', 'label' => '售后单号'], ['key' => 'order_no', 'label' => '原订单'],
            ['key' => 'type', 'label' => '类型'], ['key' => 'status', 'label' => '状态'],
            ['key' => 'amount', 'label' => '金额'],
        ], $rows, 'aftersale', 'ec.aftersale.show', null, [], 'ec.aftersale.create', '登记售后',
            filterPartial: 'ec::partials.filters',
            filterData: [
                'filterStatuses' => ['applied' => '待处理', 'approved' => '已通过', 'rejected' => '已驳回', 'completed' => '已完成'],
                'filterKeywordLabel' => '售后单号 / 订单号',
                'filterDateRange' => false,
            ]);
    }

    public function create(Request $request): View
    {
        $orderId = $request->query('order');
        $order = $orderId ? TenantContext::scopeQuery($this->db()->table('platform_orders'), 'platform_orders')->where('id', $orderId)->firstOrFail() : null;
        $items = $order ? $this->db()->table('order_items')->where('order_id', $order->id)->get() : collect();
        $orders = TenantContext::scopeQuery($this->db()->table('platform_orders'), 'platform_orders')->orderBy('id', 'desc')->limit(50)->get();

        return view('ec::aftersale.create', compact('order', 'items', 'orders'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'order_id' => ['required', 'integer', function ($attribute, $value, $fail) {
                if (! TenantContext::scopeQuery($this->db()->table('platform_orders'), 'platform_orders')->where('id', $value)->exists()) {
                    $fail('所选订单不存在');
                }
            }],
            'order_item_id' => ['nullable', 'integer', function ($attribute, $value, $fail) {
                if (! $this->db()->table('order_items')->where('id', $value)->exists()) {
                    $fail('所选订单明细不存在');
                }
            }],
            'type' => ['required', 'string', 'in:refund,return,exchange'],
            'reason' => ['nullable', 'string', 'max:160'],
            'evidence' => ['nullable', 'string'],
            'amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $order = TenantContext::scopeQuery($this->db()->table('platform_orders'), 'platform_orders')->where('id', $data['order_id'])->firstOrFail();
        $item = ($data['order_item_id'] ?? null)
            ? $this->db()->table('order_items')->where('id', $data['order_item_id'])->where('order_id', $order->id)->firstOrFail()
            : null;

        $id = app(AftersaleService::class)->create($order, $item, $data);

        return redirect()->route('ec.aftersale.show', $id)->with('status', '售后单已登记，等待处理');
    }

    public function show(int $id): View
    {
        $sale = TenantContext::scopeQuery(
            $this->db()->table('after_sales')->join('platform_orders', 'platform_orders.id', '=', 'after_sales.order_id'),
            'after_sales'
        )
            ->select('after_sales.*', 'platform_orders.order_no')->where('after_sales.id', $id)->firstOrFail();
        $canProcess = in_array($sale->status, ['applied', 'approved'], true);

        return view('ec::aftersale.show', compact('sale', 'canProcess'));
    }

    public function process(Request $request, int $id): RedirectResponse
    {
        $aftersale = TenantContext::scopeQuery($this->db()->table('after_sales'), 'after_sales')->where('id', $id)->firstOrFail();
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected,completed'],
            'return_tracking_no' => ['nullable', 'string', 'max:120'],
        ]);

        app(AftersaleService::class)->process(
            $aftersale,
            $data['decision'],
            $data['return_tracking_no'] ?? null,
            auth('ec')->id()
        );

        return redirect()->route('ec.aftersale.show', $id)->with('status', '售后处理已保存');
    }
}
