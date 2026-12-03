<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\Equipment;
use App\Modules\Mes\Models\EquipmentRepair;
use Illuminate\Support\Collection;

/**
 * 设备可靠性（P0-04）。
 *
 * 口径：
 *   - 统计窗口内（默认 30 天）以报修单为故障事件，停机时长取 down_minutes；
 *     未闭环的报修按「报修时刻 → 当前」实时累计，避免只能等修好才有数。
 *   - MTBF =（窗口小时数 − 停机小时数）/ 故障次数；无故障设备显示「—」。
 *   - MTTR = 停机小时数 / 故障次数。
 *   - 可用率 =（窗口小时数 − 停机小时数）/ 窗口小时数。
 *   - 停机原因按分类汇总，用于柏拉图和改善优先级。
 */
class ReliabilityService
{
    /**
     * @return array{rows: Collection, totals: array<string, float|int|null>, reasons: Collection, recent: Collection, days: int, from: \Illuminate\Support\Carbon}
     */
    public function summary(int $days = 30): array
    {
        $days = max(1, min(365, $days));
        $from = now()->subDays($days)->startOfDay();
        $windowHours = $days * 24;

        $equipments = Equipment::query()
            ->with(['workCenter:id,code,name'])
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'work_center_id', 'status']);

        $repairs = EquipmentRepair::query()
            ->with(['equipment:id,code,name', 'handler:id,name'])
            ->where('created_at', '>=', $from)
            ->orderByDesc('created_at')
            ->get();

        $rows = collect();
        $totalFailures = 0;
        $totalDowntime = 0;

        foreach ($equipments as $equipment) {
            $list = $repairs->where('equipment_id', $equipment->id);
            $failures = $list->count();
            $downtime = 0;

            foreach ($list as $repair) {
                $downtime += $this->effectiveMinutes($repair);
            }

            $downtimeHours = $downtime / 60;
            $operatingHours = max(0, $windowHours - $downtimeHours);

            $rows->push((object) [
                'equipment' => $equipment,
                'failures' => $failures,
                'downtime_minutes' => $downtime,
                'mtbf' => $failures > 0 ? $operatingHours / $failures : null,
                'mttr' => $failures > 0 ? $downtimeHours / $failures : null,
                'availability' => $windowHours > 0 ? $operatingHours / $windowHours * 100 : null,
                'last_fault_at' => $list->max('created_at'),
                'last_reason' => optional($list->first())->reasonLabel(),
            ]);

            $totalFailures += $failures;
            $totalDowntime += $downtime;
        }

        $rows = $rows->sortByDesc('downtime_minutes')->values();

        $totalOperating = max(0, $windowHours * max(1, $equipments->count()) - $totalDowntime / 60);

        $totals = [
            'equipments' => $equipments->count(),
            'failures' => $totalFailures,
            'downtime_minutes' => $totalDowntime,
            'operating_minutes' => (int) round($totalOperating * 60),
            'mtbf' => $totalFailures > 0 ? $totalOperating / $totalFailures : null,
            'mttr' => $totalFailures > 0 ? ($totalDowntime / 60) / $totalFailures : null,
            'availability' => $equipments->count() > 0
                ? $totalOperating / ($windowHours * $equipments->count()) * 100
                : null,
        ];

        return [
            'rows' => $rows,
            'totals' => $totals,
            'reasons' => $this->reasonPareto($repairs),
            'recent' => $repairs->take(10),
            'days' => $days,
            'from' => $from,
        ];
    }

    /** 停机原因柏拉图（按分钟汇总） */
    private function reasonPareto(Collection $repairs): Collection
    {
        $buckets = [];

        foreach ($repairs as $repair) {
            $code = (string) ($repair->downtime_reason ?: 'OTHER');
            $label = EquipmentRepair::REASONS[$code] ?? '未分类';
            $buckets[$code] ??= ['code' => $code, 'label' => $label, 'minutes' => 0, 'cases' => 0];
            $buckets[$code]['minutes'] += $this->effectiveMinutes($repair);
            $buckets[$code]['cases']++;
        }

        $total = array_sum(array_column($buckets, 'minutes'));
        usort($buckets, static fn ($a, $b) => $b['minutes'] <=> $a['minutes']);

        $cum = 0;
        return collect($buckets)->map(function ($b) use ($total, &$cum) {
            $cum += $b['minutes'];

            return (object) [
                'code' => $b['code'],
                'label' => $b['label'],
                'minutes' => (int) $b['minutes'],
                'cases' => $b['cases'],
                'pct' => $total > 0 ? $b['minutes'] / $total * 100 : 0.0,
                'cum' => $total > 0 ? $cum / $total * 100 : 0.0,
            ];
        });
    }

    /** 单条报修的有效停机分钟：已闭环取记录值，未闭环按当前时刻累计 */
    public function effectiveMinutes(EquipmentRepair $repair): int
    {
        if (in_array($repair->status, ['fixed', 'closed'], true)) {
            if ((int) $repair->down_minutes > 0) {
                return (int) $repair->down_minutes;
            }
            if ($repair->fixed_at && $repair->created_at) {
                return max(0, (int) $repair->created_at->diffInMinutes($repair->fixed_at));
            }

            return 0;
        }

        // 未闭环：已填报停机时长的以填报值为准；没填的按报修时刻实时累计
        if ((int) $repair->down_minutes > 0) {
            return (int) $repair->down_minutes;
        }

        $elapsed = $repair->created_at ? max(0, (int) $repair->created_at->diffInMinutes(now())) : 0;

        return $elapsed;
    }
}
