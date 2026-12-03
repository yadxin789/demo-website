<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\Equipment;
use App\Modules\Mes\Models\EquipmentHealthProfile;
use App\Modules\Mes\Models\EquipmentRepair;
use App\Modules\Mes\Models\EquipmentTelemetry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * 设备预测性维护（P2-02）。
 *
 * 不做机器学习，用可解释的规则评分：
 *   - 每台设备按指标配置正常/预警/报警阈值；
 *   - 对窗口内遥测算最新值、均值、极值、线性斜率、波动率、越界次数；
 *   - 指标分 = 100 − 当前越界 − 异常比例 − 恶化趋势 − 波动惩罚；
 *   - 设备分按指标权重加权，再扣近期故障/未闭环报修；
 *   - 按斜率外推“还有几天越过预警线”，生成保养建议。
 *
 * 只读遥测，不自动改设备状态、不自动开保养单，避免误报打断生产。
 */
class PredictiveMaintenanceService
{
    public const RISK_LABELS = [
        'healthy' => '良好',
        'watch' => '关注',
        'warning' => '预警',
        'critical' => '高风险',
        'unmonitored' => '未配置',
    ];

    public const STATE_LABELS = [
        'normal' => '正常',
        'warning' => '预警',
        'alarm' => '报警',
    ];

    public function __construct(private readonly OrgScope $scope)
    {
    }

    /**
     * @return array{rows: Collection, summary: array<string, mixed>, days: int, from: Carbon}
     */
    public function dashboard(int $days = 14): array
    {
        $days = max(1, min(90, $days));
        $from = now()->subDays($days)->startOfDay();

        $equipments = $this->scope->applyEquipments(Equipment::query())
            ->with(['workCenter:id,code,name'])
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'work_center_id', 'status']);

        $ids = $equipments->pluck('id')->map(fn ($id) => (int) $id)->all();

        $profiles = EquipmentHealthProfile::query()
            ->whereIn('equipment_id', $ids)
            ->where('is_active', true)
            ->orderBy('equipment_id')
            ->orderByDesc('weight')
            ->get();

        $readings = EquipmentTelemetry::query()
            ->whereIn('equipment_id', $ids)
            ->where('recorded_at', '>=', $from)
            ->orderBy('recorded_at')
            ->get(['id', 'equipment_id', 'metric', 'value', 'unit', 'recorded_at']);

        $repairs = EquipmentRepair::query()
            ->whereIn('equipment_id', $ids)
            ->where('created_at', '>=', $from)
            ->get(['id', 'equipment_id', 'status', 'created_at']);

        $rows = collect();
        $riskCounts = ['healthy' => 0, 'watch' => 0, 'warning' => 0, 'critical' => 0, 'unmonitored' => 0];
        $scoreSum = 0;
        $scoreCount = 0;
        $anomalyTotal = 0;
        $alarmTotal = 0;

        foreach ($equipments as $equipment) {
            $equipmentProfiles = $profiles->where('equipment_id', $equipment->id);
            $metrics = collect();

            foreach ($equipmentProfiles as $profile) {
                $points = $readings->where('equipment_id', $equipment->id)->where('metric', $profile->metric)->values();
                $metrics->push($this->metricAnalysis($profile, $points));
            }

            $weighted = 0;
            $weightSum = 0;
            foreach ($metrics as $metric) {
                $weight = max(1, (int) $metric->weight);
                $weighted += $metric->score * $weight;
                $weightSum += $weight;
                $anomalyTotal += $metric->anomaly_count;
                $alarmTotal += $metric->alarm_count;
            }

            $score = $weightSum > 0 ? round($weighted / $weightSum, 1) : null;
            $repairCount = $repairs->where('equipment_id', $equipment->id)->count();
            $openRepair = $repairs->where('equipment_id', $equipment->id)
                ->whereIn('status', ['open', 'handling'])
                ->isNotEmpty();

            $penalty = min(25, $repairCount * 4 + ($openRepair ? 12 : 0));
            if ($score !== null) {
                $score = max(0, round($score - $penalty, 1));
                $scoreSum += $score;
                $scoreCount++;
            }

            $risk = $this->riskLevel($score, $weightSum > 0);
            $riskCounts[$risk]++;

            $worst = $metrics->sortBy('score')->first();

            $rows->push((object) [
                'equipment' => $equipment,
                'score' => $score,
                'risk' => $risk,
                'risk_label' => self::RISK_LABELS[$risk],
                'metrics' => $metrics->sortBy('score')->values(),
                'worst' => $worst,
                'metric_count' => $metrics->count(),
                'anomaly_count' => $metrics->sum('anomaly_count'),
                'alarm_count' => $metrics->sum('alarm_count'),
                'repair_count' => $repairCount,
                'open_repair' => $openRepair,
                'suggestion' => $this->suggestion($equipment, $score, $risk, $worst, $weightSum > 0),
            ]);
        }

        $rows = $rows->sortBy(fn ($row) => [
            ['critical' => 0, 'warning' => 1, 'watch' => 2, 'healthy' => 3, 'unmonitored' => 4][$row->risk],
            $row->score ?? 101,
        ])->values();

        return [
            'rows' => $rows,
            'summary' => [
                'equipments' => $equipments->count(),
                'monitored' => $rows->where('metric_count', '>', 0)->count(),
                'healthy' => $riskCounts['healthy'],
                'watch' => $riskCounts['watch'],
                'warning' => $riskCounts['warning'],
                'critical' => $riskCounts['critical'],
                'unmonitored' => $riskCounts['unmonitored'],
                'avg_score' => $scoreCount > 0 ? round($scoreSum / $scoreCount, 1) : null,
                'anomalies' => $anomalyTotal,
                'alarms' => $alarmTotal,
            ],
            'days' => $days,
            'from' => $from,
        ];
    }

    /** 单指标分析 */
    private function metricAnalysis(EquipmentHealthProfile $profile, Collection $points): object
    {
        $values = $points->map(fn ($row) => (float) $row->value)->values();
        $count = $values->count();
        $latest = $count > 0 ? (float) $values->last() : null;
        $first = $count > 0 ? (float) $values->first() : null;
        $avg = $count > 0 ? (float) $values->avg() : null;
        $min = $count > 0 ? (float) $values->min() : null;
        $max = $count > 0 ? (float) $values->max() : null;

        $warningHigh = $this->nullableFloat($profile->warning_high);
        $warningLow = $this->nullableFloat($profile->warning_low);
        $alarmHigh = $this->nullableFloat($profile->alarm_high);
        $alarmLow = $this->nullableFloat($profile->alarm_low);

        $state = 'normal';
        $anomalies = 0;
        $alarms = 0;

        if ($count > 0) {
            if (($alarmHigh !== null && $latest >= $alarmHigh) || ($alarmLow !== null && $latest <= $alarmLow)) {
                $state = 'alarm';
            } elseif (($warningHigh !== null && $latest >= $warningHigh) || ($warningLow !== null && $latest <= $warningLow)) {
                $state = 'warning';
            }

            foreach ($values as $value) {
                if (($alarmHigh !== null && $value >= $alarmHigh) || ($alarmLow !== null && $value <= $alarmLow)) {
                    $alarms++;
                    $anomalies++;
                } elseif (($warningHigh !== null && $value >= $warningHigh) || ($warningLow !== null && $value <= $warningLow)) {
                    $anomalies++;
                }
            }
        }

        $slope = $this->slope($points, $values);
        $cv = $this->coefficientVariation($values, $avg);
        $trendPct = ($first !== null && $latest !== null && abs($first) > 0.0001)
            ? ($latest - $first) / abs($first) * 100
            : null;
        $daysToWarning = $this->daysToWarning($latest, $slope, $warningHigh, $warningLow, $state);

        $score = 100.0;
        if ($state === 'alarm') {
            $score -= 50;
        } elseif ($state === 'warning') {
            $score -= 25;
        }

        if ($count > 0) {
            $score -= min(15, $anomalies / $count * 60);
        }

        if ($daysToWarning !== null) {
            $score -= $daysToWarning <= 7 ? 12 : ($daysToWarning <= 14 ? 8 : ($daysToWarning <= 30 ? 4 : 0));
        }

        if ($cv > 0.18) {
            $score -= 10;
        } elseif ($cv > 0.10) {
            $score -= 5;
        }

        if ($avg !== null && abs($avg) > 0.0001 && $slope !== null) {
            $dailyPct = abs($slope) / abs($avg) * 100;
            if ($dailyPct > 1.5) {
                $score -= 8;
            } elseif ($dailyPct > 0.8) {
                $score -= 4;
            }
        }

        return (object) [
            'profile' => $profile,
            'metric' => $profile->metric,
            'label' => $profile->label,
            'unit' => $profile->unit,
            'weight' => max(1, (int) $profile->weight),
            'count' => $count,
            'latest' => $latest,
            'avg' => $avg,
            'min' => $min,
            'max' => $max,
            'slope' => $slope,
            'trend_pct' => $trendPct,
            'cv' => $cv,
            'state' => $state,
            'state_label' => self::STATE_LABELS[$state],
            'anomaly_count' => $anomalies,
            'alarm_count' => $alarms,
            'days_to_warning' => $daysToWarning,
            'score' => max(0, round($score, 1)),
            'series' => $points->groupBy(fn ($row) => $row->recorded_at?->format('Y-m-d') ?? '-')
                ->slice(-18, 18, true)
                ->map(function (Collection $group, string $date) {
                    return [
                        'v' => round((float) $group->avg(fn ($row) => (float) $row->value), 4),
                        't' => substr($date, 5),
                    ];
                })->values()->all(),
            'warning_high' => $warningHigh,
            'warning_low' => $warningLow,
            'alarm_high' => $alarmHigh,
            'alarm_low' => $alarmLow,
        ];
    }

    /** 最小二乘斜率（单位/天） */
    private function slope(Collection $points, Collection $values): ?float
    {
        $n = $values->count();
        if ($n < 2) {
            return null;
        }

        $firstAt = $points->first()->recorded_at;
        if (! $firstAt) {
            return null;
        }

        $xs = [];
        $ys = [];
        foreach ($points as $i => $point) {
            if (! $point->recorded_at) {
                continue;
            }
            $xs[] = $firstAt->diffInSeconds($point->recorded_at, false) / 86400;
            $ys[] = (float) $values[$i];
        }

        $m = count($xs);
        if ($m < 2) {
            return null;
        }

        $meanX = array_sum($xs) / $m;
        $meanY = array_sum($ys) / $m;
        $cov = 0.0;
        $var = 0.0;
        for ($i = 0; $i < $m; $i++) {
            $dx = $xs[$i] - $meanX;
            $cov += $dx * ($ys[$i] - $meanY);
            $var += $dx * $dx;
        }

        return $var > 0 ? $cov / $var : 0.0;
    }

    private function coefficientVariation(Collection $values, ?float $avg): float
    {
        $n = $values->count();
        if ($n < 2 || $avg === null || abs($avg) < 0.0001) {
            return 0.0;
        }

        $mean = $values->avg();
        $variance = $values->sum(fn ($v) => ((float) $v - $mean) ** 2) / $n;

        return sqrt($variance) / abs($avg);
    }

    /** 按斜率外推还有几天越过预警线；已越界或趋势背离返回 0/null */
    private function daysToWarning(?float $latest, ?float $slope, ?float $warningHigh, ?float $warningLow, string $state): ?int
    {
        if ($latest === null || $slope === null || abs($slope) < 0.00001) {
            return null;
        }

        if ($state === 'alarm' && $slope > 0) {
            return 0;
        }

        $target = null;
        if ($slope > 0 && $warningHigh !== null) {
            $target = $warningHigh;
        } elseif ($slope < 0 && $warningLow !== null) {
            $target = $warningLow;
        }

        if ($target === null) {
            return null;
        }

        if (($slope > 0 && $latest >= $target) || ($slope < 0 && $latest <= $target)) {
            return 0;
        }

        $days = ($target - $latest) / $slope;
        if ($days <= 0 || $days > 365) {
            return null;
        }

        return (int) ceil($days);
    }

    private function riskLevel(?float $score, bool $monitored): string
    {
        if (! $monitored || $score === null) {
            return 'unmonitored';
        }
        if ($score < 55) {
            return 'critical';
        }
        if ($score < 70) {
            return 'warning';
        }
        if ($score < 85) {
            return 'watch';
        }

        return 'healthy';
    }

    private function suggestion(Equipment $equipment, ?float $score, string $risk, ?object $worst, bool $monitored): string
    {
        if (! $monitored) {
            return "未配置健康阈值：请设备管理员在健康阈值维护中补充 {$equipment->code} 的监测项与预警线。";
        }

        if ($worst === null || $worst->count === 0) {
            return "已配置阈值但近窗口无遥测：检查 {$equipment->code} 的网关、采集频率和指标编码。";
        }

        $value = $this->formatValue($worst->latest, $worst->unit);
        $trend = $worst->trend_pct === null ? '' : '，窗口变化 ' . ($worst->trend_pct > 0 ? '+' : '') . number_format($worst->trend_pct, 1) . '%';
        $eta = $worst->days_to_warning !== null && $worst->days_to_warning <= 90
            ? ($worst->days_to_warning === 0 ? '，已越警戒线' : '，预计 ' . $worst->days_to_warning . ' 天后越警戒线')
            : '';

        return match ($risk) {
            'critical' => "立即停机检查：{$worst->label} 当前 {$value}{$trend}{$eta}；优先排查轴承、润滑、气路或传感器，处理后复测再开机。",
            'warning' => "3 天内安排检修：{$worst->label} 当前 {$value}{$trend}{$eta}；结合保养计划做专项点检，并缩短采集间隔。",
            'watch' => "本周复核：{$worst->label} 当前 {$value}{$trend}{$eta}；先做清洁/紧固/标定，观察 2–3 天是否继续恶化。",
            default => "按计划保养即可：{$worst->label} 当前 {$value}，健康分 " . number_format((float) $score, 1) . "；保持现有采集频率。",
        };
    }

    private function formatValue(?float $value, ?string $unit): string
    {
        if ($value === null) {
            return '—';
        }

        $digits = abs($value) >= 100 ? 0 : (abs($value) >= 10 ? 1 : 2);

        return number_format($value, $digits) . ($unit ? ' ' . $unit : '');
    }

    private function nullableFloat(mixed $value): ?float
    {
        return $value === null || $value === '' ? null : (float) $value;
    }
}
