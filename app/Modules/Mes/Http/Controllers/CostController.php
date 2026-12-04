<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers;

use App\Modules\Mes\Models\AuditLog;
use App\Modules\Mes\Models\WorkCenterRate;
use App\Modules\Mes\Models\WorkOrder;
use App\Modules\Mes\Models\WorkOrderCostEntry;
use App\Modules\Mes\Services\CostService;
use App\Modules\Mes\Services\OrgScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * 工单成本归集与成本分析（P2-03）。
 *
 * 料、工、费从既有领料与报工数据实时归集，页面只读；可维护工作中心费率卡，
 * 并登记外协、运输、返工、能耗分摊等手工费用条目。不写成本快照，不改工单状态。
 */
class CostController extends Controller
{
    public function __construct(
        private readonly CostService $cost,
        private readonly OrgScope $scope,
    ) {
    }

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $keyword = trim((string) $request->query('q', ''));

        $data = $this->cost->dashboard($this->scope);
        $rows = collect($data['rows']);

        if (array_key_exists($status, CostService::STATUS_LABELS)) {
            $rows = $rows->where('cost_status', $status)->values();
        }

        if ($keyword !== '') {
            $needle = mb_strtolower($keyword);
            $rows = $rows->filter(function (array $row) use ($needle) {
                return str_contains(mb_strtolower($row['order_no']), $needle)
                    || str_contains(mb_strtolower($row['product_code']), $needle)
                    || str_contains(mb_strtolower($row['product_name']), $needle);
            })->values();
        }

        return view('mes::cost.index', [
            'rows' => $rows,
            'summary' => $data['summary'],
            'centers' => $data['centers'],
            'products' => $data['products'],
            'top' => $data['top'],
            'rateCards' => $this->cost->rateCards($this->scope),
            'status' => $status,
            'keyword' => $keyword,
            'statusLabels' => CostService::STATUS_LABELS,
            'entryTypes' => CostService::ENTRY_TYPES,
            'canManage' => auth('mes')->user()?->hasPermissionTo('cost.manage', 'mes') ?? false,
            'orgLabel' => $this->scope->label(),
            'orgScoped' => $this->scope->hasScope(),
        ]);
    }

    public function show(int $workOrder): View
    {
        $allowed = $this->scope->applyWorkOrders(WorkOrder::query())->whereKey($workOrder)->exists();
        abort_unless($allowed, 404);

        $row = $this->cost->analyze($workOrder);
        abort_if($row === null, 404);

        return view('mes::cost.show', [
            'row' => $row,
            'order' => $row['order'],
            'entryTypes' => CostService::ENTRY_TYPES,
            'statusLabels' => CostService::STATUS_LABELS,
            'canManage' => auth('mes')->user()?->hasPermissionTo('cost.manage', 'mes') ?? false,
            'orgLabel' => $this->scope->label(),
        ]);
    }

    public function storeEntry(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'work_order_id' => ['required', 'integer'],
            'type' => ['required', 'string', 'in:'.implode(',', array_keys(CostService::ENTRY_TYPES))],
            'label' => ['required', 'string', 'max:80'],
            'amount' => ['required', 'numeric', 'between:-99999999,99999999', 'not_in:0'],
            'occurred_on' => ['nullable', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:200'],
        ], [], [
            'work_order_id' => '工单',
            'type' => '费用类型',
            'label' => '费用名称',
            'amount' => '金额',
            'occurred_on' => '发生日期',
            'note' => '备注',
        ]);

        $order = $this->scope->applyWorkOrders(WorkOrder::query())->whereKey((int) $data['work_order_id'])->first();
        abort_if($order === null, 403, '该工单不在当前组织视角内。');

        $entry = WorkOrderCostEntry::query()->create([
            'work_order_id' => $order->id,
            'type' => $data['type'],
            'label' => $data['label'],
            'amount' => round((float) $data['amount'], 2),
            'occurred_on' => $data['occurred_on'] ?? Carbon::today()->toDateString(),
            'note' => $data['note'] ?? null,
            'source' => 'manual',
            'created_by' => auth('mes')->id(),
        ]);

        AuditLog::record(AuditLog::ACTION_COST_ENTRY, "工单费用登记：{$order->order_no} / {$entry->label} / ".number_format((float) $entry->amount, 2), [
            'work_order_id' => $order->id,
            'entry_id' => $entry->id,
            'type' => $entry->type,
            'amount' => (float) $entry->amount,
        ]);

        return redirect()->route('mes.cost.show', $order->id)
            ->with('status', "已登记 {$entry->label} ".number_format((float) $entry->amount, 2).' 元。');
    }

    public function destroyEntry(int $entry): RedirectResponse
    {
        $model = WorkOrderCostEntry::query()->findOrFail($entry);
        $order = $this->scope->applyWorkOrders(WorkOrder::query())->whereKey($model->work_order_id)->first();
        abort_if($order === null, 403, '该工单不在当前组织视角内。');

        AuditLog::record(AuditLog::ACTION_COST_ENTRY, "工单费用删除：{$order->order_no} / {$model->label} / ".number_format((float) $model->amount, 2), [
            'work_order_id' => $order->id,
            'entry_id' => $model->id,
            'type' => $model->type,
            'amount' => (float) $model->amount,
        ]);

        $model->delete();

        return redirect()->route('mes.cost.show', $order->id)->with('status', '已删除费用条目。');
    }

    public function storeRate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'work_center_id' => ['required', 'integer', 'exists:mes.work_centers,id'],
            'labor_rate' => ['required', 'numeric', 'between:0,99999'],
            'machine_rate' => ['required', 'numeric', 'between:0,99999'],
            'overhead_rate' => ['required', 'numeric', 'between:0,99999'],
            'effective_from' => ['nullable', 'date'],
            'remark' => ['nullable', 'string', 'max:200'],
        ], [], [
            'work_center_id' => '工作中心',
            'labor_rate' => '人工费率',
            'machine_rate' => '机器费率',
            'overhead_rate' => '制造费用费率',
            'effective_from' => '生效日期',
            'remark' => '备注',
        ]);

        abort_unless(in_array((int) $data['work_center_id'], $this->scope->centerIds(), true), 403, '该工作中心不在当前组织视角内。');

        $rate = WorkCenterRate::query()->updateOrCreate(
            ['work_center_id' => (int) $data['work_center_id']],
            [
                'labor_rate' => round((float) $data['labor_rate'], 2),
                'machine_rate' => round((float) $data['machine_rate'], 2),
                'overhead_rate' => round((float) $data['overhead_rate'], 2),
                'effective_from' => $data['effective_from'] ?? null,
                'is_active' => true,
                'remark' => $data['remark'] ?? null,
                'source' => 'manual',
            ]
        );

        AuditLog::record(AuditLog::ACTION_COST_RATE, "工作中心费率维护：{$rate->workCenter?->code} 人工 {$rate->labor_rate} / 机器 {$rate->machine_rate} / 费用 {$rate->overhead_rate}", [
            'work_center_id' => $rate->work_center_id,
            'labor_rate' => (float) $rate->labor_rate,
            'machine_rate' => (float) $rate->machine_rate,
            'overhead_rate' => (float) $rate->overhead_rate,
        ]);

        return redirect()->route('mes.cost.index')
            ->with('status', '费率卡已保存；工单成本会立即按新费率重算。');
    }
}
