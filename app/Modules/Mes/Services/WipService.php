<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\ProductionReport;
use App\Modules\Mes\Models\WipSnapshot;
use App\Modules\Mes\Models\WorkOrder;
use Illuminate\Support\Collection;

/**
 * 在制品（WIP）台账（MES P1-03）。
 *
 * 口径（演示时这样讲）：
 *   工序前的在制 = 上道已完成数 − 本道已完成数；首道以上游按工单计划数（仅已开工算）。
 *   滞留时长 = 这批在制从「上游最后报工」起算的小时数；超过 24 小时算超期，8 小时起提醒。
 *   周转天数 = 当前在制总量 ÷ 近 7 日平均日产出（合格数）。
 *
 * 不额外落工序明细表，实时从 WorkOrderOperation 推导；每日汇总写 wip_snapshots 看趋势。
 */
class WipService
{
    public const OVERDUE_HOURS = 24;

    public const WARN_HOURS = 8;

    /**
     * 计算当前全部 WIP 行。
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(): Collection
    {
        $orders = WorkOrder::query()
            ->with([
                'product:id,code,name',
                'operations.workCenter:id,code,name',
                'operations.assignee:id,name',
            ])
            ->whereIn('status', ['released', 'in_progress'])
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        $rows = collect();
        foreach ($orders as $order) {
            $ops = $order->operations->sortBy('op_no')->values();

            foreach ($ops as $index => $op) {
                $upstream = $index === 0
                    ? ($order->status === 'in_progress' ? (float) $order->plan_qty : 0.0)
                    : (float) $ops[$index - 1]->done_qty;

                $wip = round($upstream - (float) $op->done_qty, 3);
                if ($wip <= 0) {
                    continue;
                }

                // 这批货什么时候开始等的：上游工序最后一次状态变更（报工/派工都会刷新 updated_at）
                $sourceOp = $index === 0 ? $op : $ops[$index - 1];
                $lastAt = $sourceOp->updated_at ?? $sourceOp->created_at;

                if ($sourceOp->started_at && $sourceOp->started_at->gt($lastAt)) {
                    $lastAt = $sourceOp->started_at;
                }

                $hours = max(0.0, round($lastAt->diffInMinutes(now(), false) / 60, 1));

                $rows->push([
                    'order_id' => $order->id,
                    'order_no' => $order->order_no,
                    'order_factory_id' => $order->factory_id,
                    'priority' => (int) $order->priority,
                    'order_status' => $order->status,
                    'product_code' => $order->product?->code,
                    'product_name' => $order->product?->name,
                    'plan_qty' => (float) $order->plan_qty,
                    'op_id' => $op->id,
                    'op_no' => $op->op_no,
                    'op_name' => $op->op_name,
                    'work_center_id' => $op->work_center_id,
                    'work_center' => $op->workCenter?->name,
                    'work_center_code' => $op->workCenter?->code,
                    'upstream_qty' => $upstream,
                    'done_qty' => (float) $op->done_qty,
                    'wip_qty' => $wip,
                    'last_activity_at' => $lastAt,
                    'dwell_hours' => $hours,
                    'overdue' => $hours >= self::OVERDUE_HOURS,
                    'warn' => $hours >= self::WARN_HOURS && $hours < self::OVERDUE_HOURS,
                    'assignee' => $op->assignee?->name,
                    'team' => $op->team,
                ]);
            }
        }

        return $rows->sortByDesc('dwell_hours')->values();
    }

    /** @param  Collection<int, array<string, mixed>>  $rows */
    public function stats(Collection $rows): array
    {
        $totalWip = (float) $rows->sum('wip_qty');
        $weighted = $totalWip > 0
            ? $rows->sum(fn (array $r) => $r['dwell_hours'] * $r['wip_qty']) / $totalWip
            : 0.0;

        return [
            'wip_qty' => round($totalWip, 1),
            'orders' => $rows->pluck('order_id')->unique()->count(),
            'ops' => $rows->count(),
            'overdue' => $rows->where('overdue', true)->count(),
            'warn' => $rows->where('warn', true)->count(),
            'avg_dwell' => round($weighted, 1),
            'turnover_days' => $this->turnoverDays($totalWip),
        ];
    }

    /** WIP 周转天数：当前在制 ÷ 近 7 日日均产出。 */
    public function turnoverDays(float $wip): ?float
    {
        $ok7 = (float) ProductionReport::query()
            ->where('reported_at', '>=', today()->subDays(6)->startOfDay())
            ->sum('ok_qty');

        if ($ok7 <= 0 || $wip <= 0) {
            return null;
        }

        return round($wip / ($ok7 / 7), 1);
    }

    /** 记录今天的快照（同一天重复点就更新）。 */
    public function recordSnapshot(): WipSnapshot
    {
        $rows = $this->rows();
        $stat = $this->stats($rows);

        return WipSnapshot::query()->updateOrCreate(
            ['snapshot_date' => today()->toDateString()],
            [
                'wip_qty' => (int) round($stat['wip_qty']),
                'ops_count' => $stat['ops'],
                'orders_count' => $stat['orders'],
                'overdue_ops' => $stat['overdue'],
                'avg_dwell_hours' => $stat['avg_dwell'],
                'source' => 'manual',
            ]
        );
    }

    /** 近 N 天快照（按日期升序，缺失日期由页面补空）。 */
    public function trend(int $days = 7): Collection
    {
        return WipSnapshot::query()
            ->where('snapshot_date', '>=', today()->subDays($days - 1)->toDateString())
            ->orderBy('snapshot_date')
            ->get();
    }
}
