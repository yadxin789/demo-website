<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AftersaleController extends Controller
{
    public function index(): View
    {
        $rows = $this->db()->table('after_sales')->join('platform_orders', 'platform_orders.id', '=', 'after_sales.order_id')
            ->select('after_sales.*', 'platform_orders.order_no')->orderBy('after_sales.id', 'desc')->paginate(10);

        return $this->resourceIndex('售后列表', [
            ['key' => 'code', 'label' => '售后单号'], ['key' => 'order_no', 'label' => '原订单'],
            ['key' => 'type', 'label' => '类型'], ['key' => 'status', 'label' => '状态'],
            ['key' => 'amount', 'label' => '金额'],
        ], $rows, 'aftersale', 'ec.aftersale.show');
    }

    public function show(int $id): View
    {
        $sale = $this->db()->table('after_sales')->join('platform_orders', 'platform_orders.id', '=', 'after_sales.order_id')
            ->select('after_sales.*', 'platform_orders.order_no')->where('after_sales.id', $id)->firstOrFail();

        return $this->resourceShow('售后详情：' . $sale->code, [
            ['label' => '原订单', 'value' => $sale->order_no],
            ['label' => '类型', 'value' => $sale->type],
            ['label' => '原因', 'value' => $sale->reason],
            ['label' => '状态', 'value' => $sale->status],
            ['label' => '金额', 'value' => (string) $sale->amount],
            ['label' => '凭证说明', 'value' => $sale->evidence ?: '—'],
            ['label' => '处理时间', 'value' => (string) $sale->handled_at],
        ]);
    }

    public function process(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected,completed']]);
        $status = match ($data['decision']) {
            'approved' => 'approved',
            'rejected' => 'rejected',
            default => 'completed',
        };

        $this->db()->table('after_sales')->where('id', $id)->update([
            'status' => $status, 'handler_id' => auth('ec')->id(), 'handled_at' => now(), 'updated_at' => now(),
        ]);

        return redirect()->route('ec.aftersale.show', $id)->with('status', '售后处理已保存');
    }
}
