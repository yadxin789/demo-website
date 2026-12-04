<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\BomLine;
use App\Modules\Mes\Models\ProductionReport;
use App\Modules\Mes\Models\WorkCenterRate;
use App\Modules\Mes\Models\WorkOrder;
use App\Modules\Mes\Models\WorkOrderCostEntry;
use Illuminate\Support\Collection;

/**
 * 工单成本归集与成本分析（MES P2-03）。
 *
 * 归集口径（全部实时计算，不写成本快照表）：
 * - 材料：领料行 `issued_qty × 物料标准单价 std_cost` 得到领料金额，再按产出进度
 *   `min(1, done_qty / plan_qty)` 结转到工单成本，未产出部分计为在制材料；
 * - 人工 / 机器 / 制造费用：报工分钟 ÷ 60 × 工作中心费率卡对应费率；
 * - 未报工但已产出的工序，按「标准单件工时 × 工序完成数 − 已报工分钟」计提，
 *   报工补齐后自动转为实际工时，页面标注「含计提」；
 * - 其他：`work_order_cost_entries` 手工条目（外协、运输、返工、能耗分摊），可为负冲销。
 *
 * 标准成本：BOM 用量（含损耗）× 完成数 × 标准单价 + 标准工时 × 完成数 × 费率。
 * 差异 = 实际 − 标准，仅对已产出（done_qty > 0）且有 BOM/费率的工单计算。
 *
 * 材料按产出进度结转的原因：领料通常按计划批量一次性发生，若把整批领料全部压在
 * 部分产出上，单位成本与差异会被「提前领料」放大成假超支（演示数据里可达 +100%）。
 * 结转到成本的是已产出部分，剩余领料作为在制材料单列，完工后自动全额结转。
 *
 * 费率缺失时回退到 DEFAULT_RATES 并在页面标注「默认费率」，避免因没维护费率导致成本为 0。
 */
class CostService
{
    public const DEFAULT_RATES = ['labor' => 85.0, 'machine' => 45.0, 'overhead' => 35.0];

    /** 费用条目类型 => 中文 */
    public const ENTRY_TYPES = [
        'labor' => '人工',
        'machine' => '机器',
        'overhead' => '制造费用',
        'other' => '其他',
    ];

    /** 成本状态 => 中文 */
    public const STATUS_LABELS = [
        'pending' => '待产出',
        'wip' => '在制',
        'settled' => '已完工',
    ];

    /**
     * 成本总览：工单成本行、汇总 KPI、按工作中心/产品汇总。
     *
     * @return array{rows: array<int, array<string, mixed>>, summary: array<string, mixed>, centers: array<int, array<string, mixed>>, products: array<int, array<string, mixed>>, top: array<int, array<string, mixed>>}
     */
    public function dashboard(?OrgScope $scope = null): array
    {
        $query = WorkOrder::query()->with([
            'product:id,code,name,unit,std_cost',
            'operations' => fn ($q) => $q->with('workCenter:id,code,name')->orderBy('op_no'),
            'issues.lines.material:id,code,name,spec,unit,std_cost',
        ]);

        if ($scope !== null) {
            $query = $scope->applyWorkOrders($query);
        }

        $orders = $query->orderBy('order_no')->get();

        $context = $this->context($orders);
        $rows = $orders->map(fn (WorkOrder $order) => $this->buildRow($order, $context))->all();

        return [
            'rows' => $rows,
            'summary' => $this->summarize($rows),
            'centers' => $this->byCenter($rows),
            'products' => $this->byProduct($rows),
            'top' => $this->topOrders($rows),
        ];
    }

    /** 单张工单成本明细（含材料行、工序工时行、费用条目）。 */
    public function analyze(int $workOrderId): ?array
    {
        $order = WorkOrder::query()->with([
            'product:id,code,name,unit,std_cost',
            'operations' => fn ($q) => $q->with('workCenter:id,code,name')->orderBy('op_no'),
            'issues.lines.material:id,code,name,spec,unit,std_cost',
            'factory:id,code,name',
        ])->find($workOrderId);

        if ($order === null) {
            return null;
        }

        $context = $this->context(collect([$order]));
        $row = $this->buildRow($order, $context);
        $row['order'] = $order;

        return $row;
    }

    /**
     * 费率卡列表（含未维护费率的工作中心）。
     *
     * @return Collection<int, array{work_center: mixed, rate: WorkCenterRate|null, labor_rate: float, machine_rate: float, overhead_rate: float, is_default: bool}>
     */
    public function rateCards(?OrgScope $scope = null): Collection
    {
        $centersQuery = \App\Modules\Mes\Models\WorkCenter::query()->orderBy('code');
        if ($scope !== null) {
            $centersQuery->whereIn('id', $scope->centerIds());
        }

        $rates = WorkCenterRate::query()->get()->keyBy('work_center_id');

        return $centersQuery->get()->map(function ($center) use ($rates) {
            $rate = $rates[$center->id] ?? null;

            return [
                'work_center' => $center,
                'rate' => $rate,
                'labor_rate' => $rate ? (float) $rate->labor_rate : self::DEFAULT_RATES['labor'],
                'machine_rate' => $rate ? (float) $rate->machine_rate : self::DEFAULT_RATES['machine'],
                'overhead_rate' => $rate ? (float) $rate->overhead_rate : self::DEFAULT_RATES['overhead'],
                'is_default' => $rate === null,
            ];
        });
    }

    /** 预取报工分钟、费率、费用条目、BOM 行，避免逐单查询。 */
    private function context(Collection $orders): array
    {
        $opIds = $orders->flatMap(fn (WorkOrder $order) => $order->operations->pluck('id'))->unique()->values();
        $bomIds = $orders->pluck('bom_id')->filter()->unique()->values();
        $orderIds = $orders->pluck('id')->unique()->values();

        $minutesByOp = $opIds->isEmpty()
            ? collect()
            : ProductionReport::query()
                ->whereIn('operation_id', $opIds)
                ->selectRaw('operation_id, SUM(minutes) AS minutes')
                ->groupBy('operation_id')
                ->pluck('minutes', 'operation_id');

        return [
            'minutes' => $minutesByOp,
            'rates' => WorkCenterRate::query()->where('is_active', true)->get()->keyBy('work_center_id'),
            'entries' => $orderIds->isEmpty()
                ? collect()
                : WorkOrderCostEntry::query()->whereIn('work_order_id', $orderIds)->orderBy('occurred_on')->orderBy('id')->get()->groupBy('work_order_id'),
            'boms' => $bomIds->isEmpty()
                ? collect()
                : BomLine::query()->whereIn('bom_id', $bomIds)->with('material:id,code,name,unit,std_cost')->get()->groupBy('bom_id'),
        ];
    }

    /** 计算单张工单的料工费、标准成本、差异与提示。 */
    private function buildRow(WorkOrder $order, array $context): array
    {
        $doneQty = (float) $order->done_qty;
        $planQty = (float) $order->plan_qty;

        // ---------- 材料 ----------
        $materialLines = [];
        $issuedMaterialCost = 0.0;
        foreach ($order->issues as $issue) {
            foreach ($issue->lines as $line) {
                $qty = (float) $line->issued_qty;
                if ($qty <= 0) {
                    continue;
                }
                $unitCost = (float) ($line->material?->std_cost ?? 0);
                $amount = round($qty * $unitCost, 2);
                $issuedMaterialCost += $amount;
                $materialLines[] = [
                    'issue_no' => $issue->issue_no,
                    'material_code' => $line->material?->code ?? '—',
                    'material_name' => $line->material?->name ?? '未知物料',
                    'spec' => $line->material?->spec,
                    'unit' => $line->material?->unit ?? '',
                    'qty' => round($qty, 3),
                    'unit_cost' => round($unitCost, 2),
                    'amount' => $amount,
                ];
            }
        }
        $issuedMaterialCost = round($issuedMaterialCost, 2);

        // 领料按产出进度结转到工单成本，未产出部分留作在制材料（完工自动全额结转）。
        $progress = $planQty > 0 ? min(1.0, max(0.0, $doneQty / $planQty)) : ($doneQty > 0 ? 1.0 : 0.0);
        $materialCost = round($issuedMaterialCost * $progress, 2);
        $wipMaterialCost = round($issuedMaterialCost - $materialCost, 2);
        foreach ($materialLines as $i => $line) {
            $materialLines[$i]['allocated'] = round($line['amount'] * $progress, 2);
        }

        // ---------- 工时与转换成本 ----------
        $laborRows = [];
        $laborCost = $machineCost = $overheadCost = 0.0;
        $stdLaborCost = $stdMachineCost = $stdOverheadCost = 0.0;
        $actualMinutes = $accruedMinutes = $stdMinutes = 0.0;
        $defaultRateCenters = [];

        foreach ($order->operations as $op) {
            $center = $op->workCenter;
            $rate = $center ? ($context['rates'][$center->id] ?? null) : null;
            $laborRate = $rate ? (float) $rate->labor_rate : self::DEFAULT_RATES['labor'];
            $machineRate = $rate ? (float) $rate->machine_rate : self::DEFAULT_RATES['machine'];
            $overheadRate = $rate ? (float) $rate->overhead_rate : self::DEFAULT_RATES['overhead'];
            if ($rate === null && $center !== null) {
                $defaultRateCenters[$center->code] = true;
            }

            $actual = (float) ($context['minutes'][$op->id] ?? 0);
            $opDone = (float) $op->done_qty;
            $stdPerUnit = (float) $op->std_minutes;
            $expected = $stdPerUnit * $opDone;
            $accrued = max(0.0, round($expected - $actual, 2));

            $hours = ($actual + $accrued) / 60;
            $opLabor = round($hours * $laborRate, 2);
            $opMachine = round($hours * $machineRate, 2);
            $opOverhead = round($hours * $overheadRate, 2);

            $stdHours = $stdPerUnit * $opDone / 60;
            $stdLaborCost += $stdHours * $laborRate;
            $stdMachineCost += $stdHours * $machineRate;
            $stdOverheadCost += $stdHours * $overheadRate;

            $laborCost += $opLabor;
            $machineCost += $opMachine;
            $overheadCost += $opOverhead;
            $actualMinutes += $actual;
            $accruedMinutes += $accrued;
            $stdMinutes += $expected;

            $laborRows[] = [
                'op_no' => (int) $op->op_no,
                'op_name' => $op->op_name,
                'work_center' => $center ? $center->code.' '.$center->name : '未分配',
                'center_code' => $center?->code ?? '未分配',
                'done_qty' => round($opDone, 3),
                'std_minutes' => round($stdPerUnit, 2),
                'actual_minutes' => round($actual, 2),
                'accrued_minutes' => $accrued,
                'labor_cost' => $opLabor,
                'machine_cost' => $opMachine,
                'overhead_cost' => $opOverhead,
                'total_cost' => round($opLabor + $opMachine + $opOverhead, 2),
                'default_rate' => $rate === null,
            ];
        }

        // ---------- 手工费用条目 ----------
        $entries = [];
        $entryTotals = array_fill_keys(array_keys(self::ENTRY_TYPES), 0.0);
        foreach ($context['entries'][$order->id] ?? [] as $entry) {
            $amount = (float) $entry->amount;
            if (isset($entryTotals[$entry->type])) {
                $entryTotals[$entry->type] += $amount;
            } else {
                $entryTotals['other'] += $amount;
            }
            $entries[] = [
                'id' => $entry->id,
                'type' => $entry->type,
                'type_label' => self::ENTRY_TYPES[$entry->type] ?? '其他',
                'label' => $entry->label,
                'amount' => $amount,
                'occurred_on' => $entry->occurred_on?->format('Y-m-d'),
                'note' => $entry->note,
                'source' => $entry->source,
            ];
        }

        // ---------- 标准成本 ----------
        $bomLines = $context['boms'][$order->bom_id] ?? collect();
        $stdMaterialCost = 0.0;
        foreach ($bomLines as $bl) {
            $stdMaterialCost += (float) $bl->qty_per * (1 + (float) $bl->loss_rate) * $doneQty * (float) ($bl->material?->std_cost ?? 0);
        }
        $stdMaterialCost = round($stdMaterialCost, 2);
        $stdTotal = round($stdMaterialCost + $stdLaborCost + $stdMachineCost + $stdOverheadCost, 2);
        $hasStandard = $bomLines->isNotEmpty();

        // ---------- 汇总 ----------
        $otherCost = round($entryTotals['other'] + $entryTotals['labor'] + $entryTotals['machine'] + $entryTotals['overhead'], 2);
        $laborCost = round($laborCost + $entryTotals['labor'], 2);
        $machineCost = round($machineCost + $entryTotals['machine'], 2);
        $overheadCost = round($overheadCost + $entryTotals['overhead'], 2);
        $totalCost = round($materialCost + $laborCost + $machineCost + $overheadCost + $entryTotals['other'], 2);

        $unitCost = $doneQty > 0 ? round($totalCost / $doneQty, 2) : null;
        $variance = ($hasStandard && $doneQty > 0) ? round($totalCost - $stdTotal, 2) : null;
        $varianceRate = ($variance !== null && $stdTotal > 0) ? round($variance / $stdTotal * 100, 1) : null;

        $status = $doneQty <= 0 ? 'pending' : ($order->status === 'completed' ? 'settled' : 'wip');
        $minutesTotal = $actualMinutes + $accruedMinutes;
        $coverage = $minutesTotal > 0 ? round($actualMinutes / $minutesTotal * 100, 1) : null;

        return [
            'id' => $order->id,
            'order_no' => $order->order_no,
            'status' => $order->status,
            'cost_status' => $status,
            'cost_status_label' => self::STATUS_LABELS[$status],
            'product_code' => $order->product?->code ?? '—',
            'product_name' => $order->product?->name ?? '—',
            'customer' => $order->customer,
            'plan_qty' => round($planQty, 3),
            'done_qty' => round($doneQty, 3),
            'defect_qty' => round((float) $order->defect_qty, 3),
            'material_cost' => $materialCost,
            'issued_material_cost' => $issuedMaterialCost,
            'wip_material_cost' => $wipMaterialCost,
            'progress' => round($progress * 100, 1),
            'labor_cost' => $laborCost,
            'machine_cost' => $machineCost,
            'overhead_cost' => $overheadCost,
            'other_cost' => round($entryTotals['other'], 2),
            'total_cost' => $totalCost,
            'unit_cost' => $unitCost,
            'std_material_cost' => $stdMaterialCost,
            'std_labor_cost' => round($stdLaborCost, 2),
            'std_machine_cost' => round($stdMachineCost, 2),
            'std_overhead_cost' => round($stdOverheadCost, 2),
            'std_total_cost' => $stdTotal,
            'variance' => $variance,
            'variance_rate' => $varianceRate,
            'has_standard' => $hasStandard,
            'std_minutes' => round($stdMinutes, 1),
            'actual_minutes' => round($actualMinutes, 1),
            'accrued_minutes' => round($accruedMinutes, 1),
            'coverage' => $coverage,
            'default_rate_centers' => array_keys($defaultRateCenters),
            'material_lines' => $materialLines,
            'labor_rows' => $laborRows,
            'entries' => $entries,
            'hint' => $this->hint($hasStandard, $varianceRate, $coverage, $materialCost, $doneQty, $wipMaterialCost),
        ];
    }

    /** 单张工单的成本提示，用于成本分析列表与明细页。 */
    private function hint(bool $hasStandard, ?float $varianceRate, ?float $coverage, float $materialCost, float $doneQty, float $wipMaterial = 0.0): string
    {
        if ($doneQty <= 0) {
            return $materialCost > 0
                ? '已领料但尚未产出，属于在制准备成本；完工报工后再对比标准成本。'
                : '尚未领料和产出，暂无归集成本。';
        }
        if (! $hasStandard) {
            return '缺少 BOM，无法计算标准成本；请先维护 BOM 后再做差异分析。';
        }
        if ($hasStandard && $varianceRate !== null && $varianceRate > 10) {
            return sprintf('较标准超支 %s%%，建议核查材料损耗、返工与加班工时。', number_format($varianceRate, 1));
        }
        if ($hasStandard && $varianceRate !== null && $varianceRate < -10) {
            return sprintf('较标准低 %s%%，建议确认领料与报工是否漏记。', number_format(abs($varianceRate), 1));
        }
        if ($coverage !== null && $coverage < 60) {
            return $wipMaterial > 0
                ? sprintf('报工覆盖率偏低，人工与制造费用含标准工时计提；另有 %s 元已领未产材料计入在制。', number_format($wipMaterial, 0))
                : '报工覆盖率偏低，人工与制造费用含标准工时计提；补齐报工后成本会更接近实际。';
        }

        return '成本接近标准，处于正常区间。';
    }

    /** KPI 汇总。 */
    private function summarize(array $rows): array
    {
        $total = ['material' => 0.0, 'labor' => 0.0, 'machine' => 0.0, 'overhead' => 0.0, 'other' => 0.0];
        $sum = 0.0;
        $produced = 0.0;
        $actualMinutes = 0.0;
        $allMinutes = 0.0;
        $overStd = 0;
        $varianceTotal = 0.0;
        $overVarianceTotal = 0.0;
        $collected = 0;
        $wipMaterial = 0.0;

        foreach ($rows as $row) {
            $total['material'] += $row['material_cost'];
            $total['labor'] += $row['labor_cost'];
            $total['machine'] += $row['machine_cost'];
            $total['overhead'] += $row['overhead_cost'];
            $total['other'] += $row['other_cost'];
            $sum += $row['total_cost'];
            $produced += $row['done_qty'];
            $actualMinutes += $row['actual_minutes'];
            $allMinutes += $row['actual_minutes'] + $row['accrued_minutes'];
            $wipMaterial += $row['wip_material_cost'];
            if ($row['total_cost'] > 0) {
                $collected++;
            }
            if ($row['variance_rate'] !== null && $row['variance_rate'] > 5) {
                $overStd++;
            }
            if ($row['variance'] !== null) {
                $varianceTotal += $row['variance'];
                if ($row['variance'] > 0) {
                    $overVarianceTotal += $row['variance'];
                }
            }
        }

        $sum = round($sum, 2);

        return [
            'collected_orders' => $collected,
            'total_orders' => count($rows),
            'total_cost' => $sum,
            'material_cost' => round($total['material'], 2),
            'wip_material_cost' => round($wipMaterial, 2),
            'labor_cost' => round($total['labor'], 2),
            'machine_cost' => round($total['machine'], 2),
            'overhead_cost' => round($total['overhead'], 2),
            'other_cost' => round($total['other'], 2),
            'produced_qty' => round($produced, 3),
            'avg_unit_cost' => $produced > 0 ? round($sum / $produced, 2) : null,
            'over_std_orders' => $overStd,
            'variance_total' => round($varianceTotal, 2),
            'over_variance_total' => round($overVarianceTotal, 2),
            'coverage' => $allMinutes > 0 ? round($actualMinutes / $allMinutes * 100, 1) : null,
            'composition' => [
                'material' => $sum > 0 ? round($total['material'] / $sum * 100, 1) : 0,
                'labor' => $sum > 0 ? round($total['labor'] / $sum * 100, 1) : 0,
                'machine' => $sum > 0 ? round($total['machine'] / $sum * 100, 1) : 0,
                'overhead' => $sum > 0 ? round($total['overhead'] / $sum * 100, 1) : 0,
                'other' => $sum > 0 ? round($total['other'] / $sum * 100, 1) : 0,
            ],
        ];
    }

    /** 按工作中心汇总转换成本（材料不落到工作中心）。 */
    private function byCenter(array $rows): array
    {
        $map = [];
        foreach ($rows as $row) {
            foreach ($row['labor_rows'] as $line) {
                $code = $line['center_code'];
                $map[$code] ??= [
                    'center_code' => $code,
                    'work_center' => $line['work_center'],
                    'labor_cost' => 0.0,
                    'machine_cost' => 0.0,
                    'overhead_cost' => 0.0,
                    'minutes' => 0.0,
                ];
                $map[$code]['labor_cost'] += $line['labor_cost'];
                $map[$code]['machine_cost'] += $line['machine_cost'];
                $map[$code]['overhead_cost'] += $line['overhead_cost'];
                $map[$code]['minutes'] += $line['actual_minutes'] + $line['accrued_minutes'];
            }
        }

        $list = array_map(function (array $item) {
            $item['labor_cost'] = round($item['labor_cost'], 2);
            $item['machine_cost'] = round($item['machine_cost'], 2);
            $item['overhead_cost'] = round($item['overhead_cost'], 2);
            $item['minutes'] = round($item['minutes'], 1);
            $item['total_cost'] = round($item['labor_cost'] + $item['machine_cost'] + $item['overhead_cost'], 2);

            return $item;
        }, array_values($map));

        usort($list, fn ($a, $b) => $b['total_cost'] <=> $a['total_cost']);

        return $list;
    }

    /** 按产品汇总单位成本。 */
    private function byProduct(array $rows): array
    {
        $map = [];
        foreach ($rows as $row) {
            $code = $row['product_code'];
            $map[$code] ??= [
                'product_code' => $code,
                'product_name' => $row['product_name'],
                'orders' => 0,
                'produced_qty' => 0.0,
                'material_cost' => 0.0,
                'conversion_cost' => 0.0,
                'total_cost' => 0.0,
            ];
            $map[$code]['orders']++;
            $map[$code]['produced_qty'] += $row['done_qty'];
            $map[$code]['material_cost'] += $row['material_cost'];
            $map[$code]['conversion_cost'] += $row['labor_cost'] + $row['machine_cost'] + $row['overhead_cost'] + $row['other_cost'];
            $map[$code]['total_cost'] += $row['total_cost'];
        }

        $list = array_map(function (array $item) {
            $item['material_cost'] = round($item['material_cost'], 2);
            $item['conversion_cost'] = round($item['conversion_cost'], 2);
            $item['total_cost'] = round($item['total_cost'], 2);
            $item['unit_cost'] = $item['produced_qty'] > 0 ? round($item['total_cost'] / $item['produced_qty'], 2) : null;

            return $item;
        }, array_values($map));

        usort($list, fn ($a, $b) => $b['total_cost'] <=> $a['total_cost']);

        return array_slice($list, 0, 8);
    }

    /** 成本金额最高的工单。 */
    private function topOrders(array $rows): array
    {
        $list = array_values(array_filter($rows, fn ($row) => $row['total_cost'] > 0));
        usort($list, fn ($a, $b) => $b['total_cost'] <=> $a['total_cost']);

        return array_slice($list, 0, 6);
    }
}
