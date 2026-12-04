<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\AuditLog;
use App\Modules\Mes\Models\FinishedReceipt;
use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Models\Lot;
use App\Modules\Mes\Models\Quarantine;
use App\Modules\Mes\Models\RecallDrill;
use App\Modules\Mes\Models\User;
use App\Modules\Mes\Models\WorkOrder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 召回演练（P2-05）。
 *
 * 口径：从可疑批次出发，沿 lots.parent_lot_no 逐层找下游批次（最多 8 层、500 批），
 * 汇总受影响工单、完工入库、隔离单与 NG 检验，形成可固化的召回清单。
 *
 * 边界：系统没有出库/发运/客户表，召回清单的「库存」= finished_receipts 当前入库记录，
 * 不代表已扣减出库；页面与文档都明确标注这一点。
 */
class RecallService
{
    public const MAX_DEPTH = 8;

    public const MAX_LOTS = 500;

    /**
     * 实时计算某个可疑批次的影响范围。
     *
     * @return array<string, mixed>
     */
    public function scope(string $lotNo, int $maxDepth = self::MAX_DEPTH): array
    {
        $lotNo = trim($lotNo);
        $root = Lot::query()
            ->with(['material:id,code,name,unit', 'workOrder:id,order_no,status,plan_qty,product_material_id'])
            ->where('lot_no', $lotNo)
            ->first();

        if (! $root) {
            return [
                'found' => false,
                'lot_no' => $lotNo,
                'root' => null,
                'lots' => [],
                'work_orders' => [],
                'receipts' => [],
                'quarantines' => [],
                'ng_inspections' => [],
                'totals' => $this->emptyTotals(),
                'warnings' => ['未找到该批次号，请核对采购批次 / 生产批次。'],
            ];
        }

        // 逐层向下展开，防环、限量
        $all = collect([$root]);
        $seen = [$root->lot_no => 0];
        $frontier = [$root->lot_no];
        $depthReached = 0;

        for ($depth = 1; $depth <= $maxDepth && $frontier !== []; $depth++) {
            $children = Lot::query()
                ->with(['material:id,code,name,unit', 'workOrder:id,order_no,status,plan_qty,product_material_id'])
                ->whereIn('parent_lot_no', $frontier)
                ->orderBy('id')
                ->get()
                ->filter(fn (Lot $lot) => ! isset($seen[$lot->lot_no]))
                ->take(max(0, self::MAX_LOTS - $all->count()));

            if ($children->isEmpty()) {
                break;
            }

            foreach ($children as $child) {
                $seen[$child->lot_no] = $depth;
                $all->push($child);
            }

            $depthReached = $depth;
            $frontier = $children->pluck('lot_no')->all();
        }

        $lots = $all->map(fn (Lot $lot) => [
            'lot_no' => $lot->lot_no,
            'material_code' => $lot->material?->code,
            'material_name' => $lot->material?->name,
            'unit' => $lot->material?->unit,
            'source' => $lot->source,
            'work_order_no' => $lot->workOrder?->order_no,
            'qty' => (float) $lot->qty,
            'depth' => $seen[$lot->lot_no] ?? 0,
            'parent_lot_no' => $lot->parent_lot_no,
            'produced_at' => $lot->produced_at?->toDateString(),
        ])->sortBy([['depth', 'asc'], ['lot_no', 'asc']])->values();

        $lotNos = $lots->pluck('lot_no')->all();

        $receipts = FinishedReceipt::query()
            ->with(['workOrder:id,order_no', 'material:id,code,name,unit'])
            ->whereIn('lot_no', $lotNos)
            ->orderBy('received_at')
            ->get()
            ->map(fn (FinishedReceipt $r) => [
                'receipt_no' => $r->receipt_no,
                'lot_no' => $r->lot_no,
                'work_order_no' => $r->workOrder?->order_no,
                'material_code' => $r->material?->code,
                'material_name' => $r->material?->name,
                'qty' => (float) $r->qty,
                'unit' => $r->material?->unit,
                'warehouse' => $r->warehouse,
                'received_at' => $r->received_at?->format('Y-m-d H:i'),
            ]);

        $workOrderIds = $lots->pluck('work_order_no')->filter()->all();
        $workOrders = WorkOrder::query()
            ->with('product:id,code,name,unit')
            ->whereIn('order_no', array_unique($workOrderIds))
            ->orderBy('order_no')
            ->get()
            ->map(fn (WorkOrder $o) => [
                'order_no' => $o->order_no,
                'product_code' => $o->product?->code,
                'product_name' => $o->product?->name,
                'status' => $o->status,
                'plan_qty' => (float) $o->plan_qty,
                'done_qty' => (float) $o->done_qty,
            ]);

        $quarantines = Quarantine::query()
            ->whereIn('lot_no', $lotNos)
            ->orderByDesc('id')
            ->get()
            ->map(fn (Quarantine $q) => [
                'quarantine_no' => $q->quarantine_no,
                'lot_no' => $q->lot_no,
                'qty' => (float) $q->qty,
                'unit' => $q->unit,
                'status' => $q->status,
                'status_label' => Quarantine::STATUSES[$q->status] ?? $q->status,
                'reason' => $q->reason,
                'location' => $q->location,
            ]);

        $orderIds = WorkOrder::query()->whereIn('order_no', $workOrders->pluck('order_no')->all())->pluck('id')->all();
        $ng = Inspection::query()
            ->whereIn('work_order_id', $orderIds)
            ->where('result', 'ng')
            ->orderByDesc('inspected_at')
            ->limit(20)
            ->get()
            ->map(fn (Inspection $i) => [
                'inspection_no' => $i->inspection_no,
                'work_order_id' => $i->work_order_id,
                'type' => $i->type,
                'inspected_at' => $i->inspected_at?->format('Y-m-d H:i'),
            ]);

        $totals = [
            'lots' => $lots->count(),
            'work_orders' => $workOrders->count(),
            'receipts' => $receipts->count(),
            'qty' => round((float) $receipts->sum('qty'), 3),
            'quarantined_qty' => round((float) $quarantines->sum('qty'), 3),
            'quarantines' => $quarantines->count(),
            'ng_inspections' => $ng->count(),
            'depth' => $depthReached,
            'root_qty' => (float) $root->qty,
        ];

        $warnings = [];
        if ($depthReached >= self::MAX_DEPTH) {
            $warnings[] = '已展开到第 '.self::MAX_DEPTH.' 层，若仍有下游请人工确认是否存在更深层级。';
        }
        if ($lots->count() >= self::MAX_LOTS) {
            $warnings[] = '批次数量已到上限 '.self::MAX_LOTS.' 条，清单可能不完整。';
        }
        if ($receipts->isEmpty()) {
            $warnings[] = '该链路没有完工入库记录，召回清单只能覆盖批次与工单，库存数量为 0。';
        }

        return [
            'found' => true,
            'lot_no' => $lotNo,
            'root' => [
                'lot_no' => $root->lot_no,
                'material_code' => $root->material?->code,
                'material_name' => $root->material?->name,
                'unit' => $root->material?->unit,
                'source' => $root->source,
                'qty' => (float) $root->qty,
                'work_order_no' => $root->workOrder?->order_no,
                'produced_at' => $root->produced_at?->toDateString(),
            ],
            'lots' => $lots->all(),
            'work_orders' => $workOrders->all(),
            'receipts' => $receipts->all(),
            'quarantines' => $quarantines->all(),
            'ng_inspections' => $ng->all(),
            'totals' => $totals,
            'warnings' => $warnings,
        ];
    }

    /**
     * 发起一次召回演练，把当前影响范围固化成快照。
     */
    public function createDrill(string $lotNo, string $triggerType, string $reason, User $user): RecallDrill
    {
        if (! array_key_exists($triggerType, RecallDrill::TRIGGERS)) {
            throw ValidationException::withMessages(['trigger_type' => '请选择有效的召回触发类型。']);
        }

        $scope = $this->scope($lotNo);
        if (! $scope['found']) {
            throw ValidationException::withMessages(['lot_no' => '未找到批次 '.$lotNo.'，请先在批次追溯中确认批次号。']);
        }

        $drill = DB::connection('mes')->transaction(function () use ($scope, $triggerType, $reason, $user) {
            $drill = RecallDrill::create([
                'drill_no' => $this->nextDrillNo(),
                'lot_no' => $scope['lot_no'],
                'trigger_type' => $triggerType,
                'reason' => $reason,
                'status' => 'issued',
                'depth' => $scope['totals']['depth'],
                'affected_lots' => $scope['totals']['lots'],
                'affected_work_orders' => $scope['totals']['work_orders'],
                'affected_receipts' => $scope['totals']['receipts'],
                'affected_qty' => $scope['totals']['qty'],
                'quarantined_qty' => $scope['totals']['quarantined_qty'],
                'snapshot' => $scope,
                'created_by' => $user->name,
                'issued_by' => $user->name,
                'issued_at' => now(),
            ]);

            AuditLog::record(AuditLog::ACTION_RECALL_DRILL, "发起召回演练：{$drill->drill_no} 批次 {$drill->lot_no}", [
                'drill_no' => $drill->drill_no,
                'lot_no' => $drill->lot_no,
                'trigger_type' => $triggerType,
                'affected_lots' => $drill->affected_lots,
                'affected_work_orders' => $drill->affected_work_orders,
                'affected_receipts' => $drill->affected_receipts,
                'affected_qty' => (float) $drill->affected_qty,
            ]);

            return $drill;
        });

        return $drill->refresh();
    }

    public function close(RecallDrill $drill, User $user, string $note): RecallDrill
    {
        if ($drill->isClosed()) {
            throw ValidationException::withMessages(['drill' => '该演练已关闭，无需重复关闭。']);
        }

        $drill->update([
            'status' => 'closed',
            'closed_by' => $user->name,
            'closed_at' => now(),
            'close_note' => $note,
        ]);

        AuditLog::record(AuditLog::ACTION_RECALL_DRILL, "关闭召回演练：{$drill->drill_no} 批次 {$drill->lot_no}", [
            'drill_no' => $drill->drill_no,
            'lot_no' => $drill->lot_no,
            'close_note' => $note,
        ]);

        return $drill->refresh();
    }

    /**
     * 演练总览：KPI + 最近演练单。
     *
     * @return array{summary: array<string, mixed>, drills: Collection<int, RecallDrill>}
     */
    public function overview(): array
    {
        $base = RecallDrill::query();

        return [
            'summary' => [
                'total' => (clone $base)->count(),
                'open' => (clone $base)->where('status', 'issued')->count(),
                'closed' => (clone $base)->where('status', 'closed')->count(),
                'affected_qty' => (float) (clone $base)->sum('affected_qty'),
                'lot_count' => (clone $base)->distinct()->count('lot_no'),
            ],
            'drills' => (clone $base)->latest('issued_at')->latest('id')->limit(30)->get(),
        ];
    }

    private function nextDrillNo(): string
    {
        $prefix = 'RC-'.now()->format('Ymd').'-';

        for ($i = 1; $i <= 999; $i++) {
            $no = $prefix.str_pad((string) $i, 3, '0', STR_PAD_LEFT);
            if (! RecallDrill::query()->where('drill_no', $no)->exists()) {
                return $no;
            }
        }

        return $prefix.str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
    }

    /** @return array<string, int|float> */
    private function emptyTotals(): array
    {
        return [
            'lots' => 0,
            'work_orders' => 0,
            'receipts' => 0,
            'qty' => 0,
            'quarantined_qty' => 0,
            'quarantines' => 0,
            'ng_inspections' => 0,
            'depth' => 0,
            'root_qty' => 0,
        ];
    }
}
