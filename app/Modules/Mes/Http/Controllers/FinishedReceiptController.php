<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers;

use App\Modules\Mes\Models\FinishedReceipt;
use App\Modules\Mes\Models\WorkOrder;
use App\Modules\Mes\Services\CompletionService;
use App\Modules\Mes\Services\DataScope;
use App\Modules\Mes\Services\MesScanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 完工入库（MES，M7 增补）。
 *
 * 列表看已入库批次，入库动作从工单详情发起（也支持在这个页面直接给选定工单入库）。
 */
class FinishedReceiptController extends Controller
{
    public function __construct(
        private readonly CompletionService $service,
        private readonly MesScanService $scan,
        private readonly DataScope $dataScope,
    ) {
    }

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        $receipts = FinishedReceipt::query()
            ->whereHas('workOrder', fn ($wo) => $this->dataScope->applyWorkOrders($wo))
            ->with(['workOrder:id,order_no,status', 'material:id,code,name,unit', 'receiver:id,name'])
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($w) use ($q) {
                    $w->where('lot_no', 'like', "%{$q}%")
                        ->orWhere('receipt_no', 'like', "%{$q}%")
                        ->orWhereHas('workOrder', fn ($wo) => $wo->where('order_no', 'like', "%{$q}%"))
                        ->orWhereHas('material', fn ($m) => $m->where('name', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%"));
                });
            })
            ->latest('received_at')
            ->paginate(15)
            ->withQueryString();

        $openOrders = $this->dataScope->applyWorkOrders(WorkOrder::query())
            ->with('product:id,code,name,unit')
            ->whereIn('status', ['released', 'in_progress', 'completed'])
            ->orderByRaw("case status when 'in_progress' then 0 when 'released' then 1 else 2 end")
            ->orderBy('plan_end');

        // 扫码带入：扫工单号 → 只看这张工单；扫批次号 → 定位其工单并把批次号带进入库框
        $scanCode = trim((string) $request->query('scan', ''));
        $scanHit = null;
        $scanLotNo = null;
        $scanOrderId = null;
        if ($scanCode !== '') {
            $scanHit = $this->scan->resolveAndRecord($scanCode, 'lookup', auth('mes')->id());
            if ($scanHit['ok'] && $scanHit['code_type'] === 'work_order') {
                $scanOrderId = (int) $scanHit['ref_id'];
            } elseif ($scanHit['ok'] && $scanHit['code_type'] === 'lot') {
                $scanLotNo = $scanHit['code'];
                $scanOrderId = $scanHit['payload']['work_order_id'] ?? null;
            }
            if ($scanOrderId) {
                $openOrders->where('id', $scanOrderId);
            }
        }

        $openOrders = $openOrders->get();
        $openOrders->load(['inspections' => fn ($query) => $query
            ->where('type', 'OQC')
            ->where('result', 'pass')
            ->where('release_status', 'released')
            ->whereNotNull('released_at')
            ->whereNotNull('lot_no')
            ->orderBy('id')]);
        $receiptBase = fn () => FinishedReceipt::query()
            ->whereHas('workOrder', fn ($wo) => $this->dataScope->applyWorkOrders($wo));

        return view('mes::receipts.index', [
            'receipts' => $receipts,
            'q' => $q,
            'openOrders' => $openOrders,
            'scanCode' => $scanCode,
            'scanHit' => $scanHit,
            'scanLotNo' => $scanLotNo,
            'scanOrderId' => $scanOrderId,
            'stat' => [
                'today_qty' => (float) $receiptBase()->whereDate('received_at', now()->toDateString())->sum('qty'),
                'month_qty' => (float) $receiptBase()->whereMonth('received_at', now()->month)->whereYear('received_at', now()->year)->sum('qty'),
                'lots' => $receiptBase()->distinct('lot_no')->count('lot_no'),
            ],
        ]);
    }

    public function store(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        $this->dataScope->assertWorkOrder($workOrder);

        $data = $request->validate([
            'qty' => ['required', 'numeric', 'min:0.001', 'max:999999'],
            'warehouse' => ['nullable', 'string', 'max:32'],
            'lot_no' => ['nullable', 'string', 'max:64'],
            'remark' => ['nullable', 'string', 'max:200'],
        ], [], ['qty' => '入库数量', 'warehouse' => '入库仓', 'lot_no' => '批次号', 'remark' => '备注']);

        $result = $this->service->receive($workOrder, $data, auth('mes')->id());

        return redirect()
            ->route('mes.work-orders.show', $workOrder)
            ->with($result['ok'] ? 'status' : 'error', $result['message']);
    }

    public function close(WorkOrder $workOrder): RedirectResponse
    {
        $this->dataScope->assertWorkOrder($workOrder);

        $result = $this->service->close($workOrder);

        return redirect()
            ->route('mes.work-orders.show', $workOrder)
            ->with($result['ok'] ? 'status' : 'error', $result['message']);
    }
}
