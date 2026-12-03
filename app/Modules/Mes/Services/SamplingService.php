<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Models\InspectionTemplate;
use App\Modules\Mes\Models\SamplingPlan;
use App\Modules\Mes\Models\WorkOrder;
use App\Modules\Mes\Models\WorkOrderOperation;

/**
 * AQL 抽样（MES P1-04）。
 *
 * 产品逻辑：
 *   1. 批量 N + AQL 在方案表里检索到一条方案：样本量 n、接收数 Ac、拒收数 Re。
 *   2. 抽 n 件全检，发现 d 件不良：d ≤ Ac 接收整批，d ≥ Re 拒收整批。
 *   3. 检验单同时保留逐项实测（外观/尺寸/功能），抽样结论与项目结论任一不合格即整批不合格。
 *
 * 方案表按「批量区间 + AQL」维护，默认参考 GB/T 2828.1-2012 一般检验水平 II 的常用档，
 * 企业可在页面上按自己的验收规则调整批量段与 Ac/Re。
 */
class SamplingService
{
    /** 按批量和 AQL 找一条启用中的方案。 */
    public function resolve(float $lotQty, float $aql, string $severity = 'normal'): ?SamplingPlan
    {
        if ($lotQty <= 0 || $aql <= 0) {
            return null;
        }

        return SamplingPlan::query()
            ->where('is_active', true)
            ->where('severity', $severity)
            ->where('aql', $aql)
            ->where('lot_min', '<=', $lotQty)
            ->where(function ($q) use ($lotQty) {
                $q->whereNull('lot_max')->orWhere('lot_max', '>=', $lotQty);
            })
            ->orderBy('lot_min')
            ->first();
    }

    /** 接收 / 拒收判定：d ≤ Ac 接收；d ≥ Re 拒收（正常方案 Re=Ac+1）。 */
    public function judge(int $defects, SamplingPlan $plan): string
    {
        return $defects <= $plan->accept_no ? 'pass' : 'fail';
    }

    /** 检验单的批量：有工序取工序计划数，否则取工单计划数。 */
    public function lotQty(Inspection $inspection): int
    {
        $qty = 0;

        if ($inspection->operation_id) {
            $qty = (int) WorkOrderOperation::query()->whereKey($inspection->operation_id)->value('plan_qty');
        }

        if ($qty <= 0 && $inspection->work_order_id) {
            $qty = (int) WorkOrder::query()->whereKey($inspection->work_order_id)->value('plan_qty');
        }

        return max(0, $qty);
    }

    /**
     * 检验单的抽样上下文：AQL（本单优先，其次模板）、批量、方案、样本量、Ac/Re。
     *
     * 这里直接按 id 查模板与工序的字段，避免列表/详情只 select 了部分列导致关系对象缺属性。
     *
     * @return array<string, mixed>|null
     */
    public function context(Inspection $inspection): ?array
    {
        $aql = $inspection->sampling_aql !== null
            ? (float) $inspection->sampling_aql
            : (float) ($inspection->template_id
                ? InspectionTemplate::query()->whereKey($inspection->template_id)->value('sampling_aql')
                : 0);

        if ($aql <= 0) {
            return null;
        }

        $lot = $inspection->lot_qty !== null && (int) $inspection->lot_qty > 0
            ? (int) $inspection->lot_qty
            : $this->lotQty($inspection);

        $plan = $this->resolve((float) $lot, $aql);

        if (! $plan) {
            return [
                'aql' => $aql,
                'lot_qty' => $lot,
                'plan' => null,
                'sample_size' => null,
                'accept_no' => null,
                'reject_no' => null,
                'defects' => $inspection->sample_defects,
                'verdict' => null,
            ];
        }

        return [
            'aql' => $aql,
            'lot_qty' => $lot,
            'plan' => $plan,
            'sample_size' => $plan->sample_size,
            'accept_no' => $plan->accept_no,
            'reject_no' => $plan->reject_no,
            'defects' => $inspection->sample_defects,
            'verdict' => $inspection->sample_defects === null ? null : $this->judge((int) $inspection->sample_defects, $plan),
        ];
    }

    /** 页面 KPI 与方案档位。 @return array<string, mixed> */
    public function stats(): array
    {
        $active = SamplingPlan::query()->where('is_active', true);

        return [
            'plans' => (clone $active)->count(),
            'aql_count' => (clone $active)->distinct()->count('aql'),
            'max_lot' => (clone $active)->whereNotNull('lot_max')->max('lot_max'),
            'sampled' => Inspection::query()->whereNotNull('sampling_aql')->count(),
            'sampled_today' => Inspection::query()
                ->whereNotNull('sampling_aql')
                ->whereDate('inspected_at', now()->toDateString())
                ->count(),
        ];
    }

    /**
     * 新方案与同 AQL 的既有区间是否重叠。
     *
     * @return SamplingPlan|null 第一条冲突方案
     */
    public function overlap(float $aql, int $min, ?int $max, ?int $ignoreId = null): ?SamplingPlan
    {
        return SamplingPlan::query()
            ->where('is_active', true)
            ->where('aql', $aql)
            ->when($ignoreId, fn ($q, $id) => $q->where('id', '!=', $id))
            ->where('lot_min', '<=', $max ?? 999999999)
            ->where(function ($q) use ($min) {
                $q->whereNull('lot_max')->orWhere('lot_max', '>=', $min);
            })
            ->first();
    }
}
