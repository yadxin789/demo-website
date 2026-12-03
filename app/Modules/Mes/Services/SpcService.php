<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\Defect;
use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Models\InspectionResult;
use App\Modules\Mes\Models\InspectionTemplate;
use App\Modules\Mes\Models\SpcAlarm;
use Illuminate\Support\Collection;

/**
 * SPC 统计过程控制（P0-03）。
 *
 * 数据来源只用既有 inspection_results，不新建样本表：
 *   - 控制图：按「模板 + 检验项 + 时段」取数值实测值，默认 5 个连续检验为一个子组，
 *     算 X̄-R 图（子组不足时退化为单值-移动极差图，页面会标注）。
 *   - 过程能力：Cp / Cpk 用组内标准差（R̄/d2），Ppk 用整体样本标准差。
 *   - 不良柏拉图：按 defect_code 汇总数量与占比、累计占比。
 *   - 超限告警：检验提交时落 spc_alarms（规格超差 spec / 过程失控 control）。
 */
class SpcService
{
    /** 子组大小 → A2 / d2 / D4 / D3 控制图常数（GB/T 4091 常用表） */
    private const CONSTANTS = [
        2 => ['a2' => 1.880, 'd2' => 1.128, 'd4' => 3.267, 'd3' => 0.0],
        3 => ['a2' => 1.023, 'd2' => 1.693, 'd4' => 2.574, 'd3' => 0.0],
        4 => ['a2' => 0.729, 'd2' => 2.059, 'd4' => 2.282, 'd3' => 0.0],
        5 => ['a2' => 0.577, 'd2' => 2.326, 'd4' => 2.114, 'd3' => 0.0],
        6 => ['a2' => 0.483, 'd2' => 2.534, 'd4' => 2.004, 'd3' => 0.0],
        7 => ['a2' => 0.419, 'd2' => 2.704, 'd4' => 1.924, 'd3' => 0.076],
        8 => ['a2' => 0.373, 'd2' => 2.847, 'd4' => 1.864, 'd3' => 0.136],
        9 => ['a2' => 0.337, 'd2' => 2.970, 'd4' => 1.816, 'd3' => 0.184],
        10 => ['a2' => 0.308, 'd2' => 3.078, 'd4' => 1.777, 'd3' => 0.223],
    ];

    /** 不良代码 → 中文名（与不良记录页一致） */
    public const DEFECT_LABELS = [
        'WELD-COLD' => '虚焊 / 冷焊',
        'SOLDER-BRIDGE' => '连锡短路',
        'COMP-SHIFT' => '元件偏移',
        'SCRATCH' => '外观划伤',
        'FUNC-FAIL' => '功能不通',
    ];

    /**
     * 可做 SPC 的「模板 + 检验项」清单（只列能转成数字的项）。
     *
     * @return array<int, array{key: string, template_id: int, template_code: string, template_name: string, item: string, unit: string, lsl: float|null, usl: float|null}>
     */
    public function metrics(): array
    {
        $out = [];

        foreach (InspectionTemplate::query()->where('is_active', true)->orderBy('id')->get() as $template) {
            foreach ((array) $template->items as $item) {
                $name = (string) ($item['name'] ?? '');
                if ($name === '' || ! $this->specOf($item)) {
                    continue;
                }

                $lsl = $this->numberOrNull($item['min'] ?? null);
                $usl = $this->numberOrNull($item['max'] ?? null);

                // 只有「std 是纯数字」或配了 min/max 的项才适合做控制图
                if ($lsl === null && $usl === null && $this->numberOrNull($item['std'] ?? null) === null) {
                    continue;
                }

                $out[] = [
                    'key' => $template->id . ':' . $name,
                    'template_id' => (int) $template->id,
                    'template_code' => (string) $template->code,
                    'template_name' => (string) $template->name,
                    'item' => $name,
                    'unit' => (string) ($item['unit'] ?? ''),
                    'lsl' => $lsl,
                    'usl' => $usl,
                ];
            }
        }

        return $out;
    }

    /** 把 key（template_id:item）解析成 metric，非法或缺省时取第一个 */
    public function resolveMetric(string $key): ?array
    {
        $metrics = $this->metrics();

        foreach ($metrics as $metric) {
            if ($metric['key'] === $key) {
                return $metric;
            }
        }

        return $metrics[0] ?? null;
    }

    /**
     * 单个检验项的过程分析。
     *
     * @return array{samples: array<int, array{value: float, at: string, no: string}>, stats: array<string, float|int|null>, chart: array<string, mixed>, rules: array<int, string>, metric: array<string, mixed>}
     */
    public function analysis(array $metric, int $days, int $subgroup): array
    {
        $days = max(1, min(365, $days));
        $subgroup = max(2, min(10, $subgroup));

        $rows = InspectionResult::query()
            ->join('inspections', 'inspections.id', '=', 'inspection_results.inspection_id')
            ->where('inspections.template_id', $metric['template_id'])
            ->where('inspection_results.item_name', $metric['item'])
            ->whereNotNull('inspections.inspected_at')
            ->where('inspections.inspected_at', '>=', now()->subDays($days)->startOfDay())
            ->orderBy('inspections.inspected_at')
            ->orderBy('inspection_results.id')
            ->get([
                'inspection_results.actual_value',
                'inspections.inspected_at',
                'inspections.inspection_no',
            ]);

        $samples = [];
        $values = [];

        foreach ($rows as $row) {
            $value = $this->toNumber((string) $row->actual_value);
            if ($value === null) {
                continue;
            }
            $values[] = $value;
            $samples[] = [
                'value' => $value,
                'at' => (string) $row->inspected_at,
                'no' => (string) $row->inspection_no,
            ];
        }

        $stats = $this->stats($values, $metric['lsl'], $metric['usl'], $subgroup);
        [$chart, $rules] = $this->chart($values, $subgroup);

        // 组内标准差用于 Cp/Cpk；样本不足时退回整体标准差
        $sigmaWithin = $chart['sigma_within'] ?: $stats['sd'];
        $stats['sigma_within'] = $sigmaWithin;
        $stats['cp'] = $this->cp($metric['lsl'], $metric['usl'], $sigmaWithin);
        $stats['cpk'] = $this->cpk($stats['mean'], $metric['lsl'], $metric['usl'], $sigmaWithin);
        $stats['ppk'] = $this->cpk($stats['mean'], $metric['lsl'], $metric['usl'], $stats['sd']);
        $stats['out_of_spec'] = $this->outOfSpecCount($values, $metric['lsl'], $metric['usl']);

        return [
            'metric' => $metric,
            'samples' => $samples,
            'stats' => $stats,
            'chart' => $chart,
            'rules' => $rules,
        ];
    }

    /** 不良柏拉图：按不良代码汇总数量、占比、累计占比 */
    public function pareto(int $days): Collection
    {
        $days = max(1, min(365, $days));

        $rows = Defect::query()
            ->where('created_at', '>=', now()->subDays($days)->startOfDay())
            ->groupBy('defect_code')
            ->selectRaw('defect_code, SUM(qty) as qty, COUNT(*) as cases')
            ->orderByDesc('qty')
            ->get();

        $total = (float) $rows->sum(static fn ($r) => (float) $r->qty);
        $cum = 0.0;

        return $rows->map(function ($r) use ($total, &$cum) {
            $qty = (float) $r->qty;
            $cum += $qty;

            return (object) [
                'code' => (string) $r->defect_code,
                'label' => self::DEFECT_LABELS[$r->defect_code] ?? (string) $r->defect_code,
                'qty' => $qty,
                'cases' => (int) $r->cases,
                'pct' => $total > 0 ? $qty / $total * 100 : 0.0,
                'cum' => $total > 0 ? $cum / $total * 100 : 0.0,
            ];
        });
    }

    /** 最近告警（未确认优先） */
    public function alarms(int $days = 30, int $limit = 30): Collection
    {
        return SpcAlarm::query()
            ->with('ackUser')
            ->where('created_at', '>=', now()->subDays(max(1, $days))->startOfDay())
            ->orderByRaw("case when status = 'open' then 0 else 1 end")
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * 检验提交时落告警（同一次检验重复提交会先清旧的）。
     *
     * @param  array<int, array<string, mixed>>  $items  模板项
     * @param  array<int, array<string, string>>  $rows  判定明细
     */
    public function recordAlarms(Inspection $inspection, array $items, array $rows): void
    {
        SpcAlarm::query()->where('inspection_id', $inspection->id)->delete();

        foreach ($items as $i => $item) {
            $raw = (string) ($rows[$i]['actual'] ?? '');
            $value = $this->toNumber($raw);
            if ($value === null) {
                continue;
            }

            $lsl = $this->numberOrNull($item['min'] ?? null);
            $usl = $this->numberOrNull($item['max'] ?? null);
            $name = (string) ($item['name'] ?? ('项目 ' . ($i + 1)));

            $base = [
                'inspection_id' => $inspection->id,
                'inspection_no' => $inspection->inspection_no,
                'template_id' => $inspection->template_id,
                'operation_id' => $inspection->operation_id,
                'item_name' => $name,
                'value' => $value,
                'lsl' => $lsl,
                'usl' => $usl,
            ];

            $specViolation = ($lsl !== null && $value < $lsl) || ($usl !== null && $value > $usl);
            if ($specViolation) {
                $range = trim(($lsl !== null ? 'LSL ' . $lsl : '') . ($lsl !== null && $usl !== null ? ' / ' : '') . ($usl !== null ? 'USL ' . $usl : ''));
                SpcAlarm::query()->create($base + [
                    'rule' => 'spec',
                    'severity' => 'alarm',
                    'message' => "{$name} 实测 {$value} 超出规格（{$range}）",
                    'status' => 'open',
                ]);
                continue;
            }

            // 过程失控：与同模板同项的历史 90 天数据比，落在 3σ 之外
            $history = InspectionResult::query()
                ->join('inspections', 'inspections.id', '=', 'inspection_results.inspection_id')
                ->where('inspections.template_id', $inspection->template_id)
                ->where('inspection_results.item_name', $name)
                ->where('inspections.id', '!=', $inspection->id)
                ->where('inspections.inspected_at', '>=', now()->subDays(90))
                ->pluck('inspection_results.actual_value');

            $nums = [];
            foreach ($history as $h) {
                $n = $this->toNumber((string) $h);
                if ($n !== null) {
                    $nums[] = $n;
                }
            }

            if (count($nums) < 20) {
                continue;
            }

            $mean = array_sum($nums) / count($nums);
            $sd = $this->sampleSd($nums);
            if ($sd <= 0) {
                continue;
            }

            if (abs($value - $mean) > 3 * $sd) {
                SpcAlarm::query()->create($base + [
                    'rule' => 'control',
                    'severity' => 'warn',
                    'message' => sprintf('%s 实测 %s 超出历史 3σ 控制限（均值 %s，σ %s）', $name, $value, round($mean, 3), round($sd, 3)),
                    'status' => 'open',
                ]);
            }
        }
    }

    /** 基础统计（均值、整体标准差、极值、超规格数） */
    private function stats(array $values, ?float $lsl, ?float $usl, int $subgroup): array
    {
        $n = count($values);

        return [
            'count' => $n,
            'mean' => $n > 0 ? array_sum($values) / $n : null,
            'sd' => $n > 1 ? $this->sampleSd($values) : null,
            'min' => $n > 0 ? min($values) : null,
            'max' => $n > 0 ? max($values) : null,
            'lsl' => $lsl,
            'usl' => $usl,
            'subgroup' => $subgroup,
        ];
    }

    /**
     * 控制图：优先 X̄-R（子组），样本不足两组时退化为单值-移动极差。
     *
     * @return array{0: array<string, mixed>, 1: array<int, string>}
     */
    private function chart(array $values, int $n): array
    {
        $const = self::CONSTANTS[$n] ?? self::CONSTANTS[5];
        $groups = [];
        $full = 0;
        $mode = 'xbar-r';

        if (count($values) >= $n * 2) {
            for ($i = 0; $i + $n <= count($values); $i += $n) {
                $chunk = array_slice($values, $i, $n);
                $groups[] = [
                    'mean' => array_sum($chunk) / $n,
                    'range' => max($chunk) - min($chunk),
                ];
            }
            $full = count($groups);
            $grand = array_sum(array_column($groups, 'mean')) / max(1, $full);
            $rbar = array_sum(array_column($groups, 'range')) / max(1, $full);
            $sigma = $rbar / $const['d2'];
            $xUcl = $grand + $const['a2'] * $rbar;
            $xLcl = $grand - $const['a2'] * $rbar;
            $rUcl = $const['d4'] * $rbar;
            $rLcl = $const['d3'] * $rbar;
            $points = array_column($groups, 'mean');
            $rPoints = array_column($groups, 'range');
            $center = $grand;
        } else {
            $mode = 'individual';
            $points = $values;
            $rPoints = [];
            for ($i = 1; $i < count($values); $i++) {
                $rPoints[] = abs($values[$i] - $values[$i - 1]);
            }
            $center = count($values) > 0 ? array_sum($values) / count($values) : 0.0;
            $sigma = count($values) > 1 ? $this->sampleSd($values) : 0.0;
            $xUcl = $center + 3 * $sigma;
            $xLcl = $center - 3 * $sigma;
            $rbar = count($rPoints) > 0 ? array_sum($rPoints) / count($rPoints) : 0.0;
            $rUcl = 3.267 * $rbar;   // n=2 的 D4
            $rLcl = 0.0;
        }

        $rules = $this->detectRules($points, $center, $xUcl, $xLcl);

        return [[
            'mode' => $mode,
            'subgroup' => $n,
            'points' => array_map(static fn ($v) => round((float) $v, 4), $points),
            'r_points' => array_map(static fn ($v) => round((float) $v, 4), $rPoints),
            'center' => round((float) $center, 4),
            'ucl' => round((float) $xUcl, 4),
            'lcl' => round((float) $xLcl, 4),
            'r_center' => round((float) $rbar, 4),
            'r_ucl' => round((float) $rUcl, 4),
            'r_lcl' => round((float) $rLcl, 4),
            'sigma_within' => $sigma,
            'groups' => $full,
        ], $rules];
    }

    /** 控制图判异规则（展示用，命中即提示） */
    private function detectRules(array $points, float $center, float $ucl, float $lcl): array
    {
        $rules = [];
        $outside = 0;
        foreach ($points as $p) {
            if ($p > $ucl || $p < $lcl) {
                $outside++;
            }
        }
        if ($outside > 0) {
            $rules[] = "有 {$outside} 个点超出控制限";
        }

        $same = 1;
        for ($i = 1; $i < count($points); $i++) {
            $same = (($points[$i] > $center) === ($points[$i - 1] > $center)) ? $same + 1 : 1;
            if ($same >= 7) {
                $rules[] = '连续 7 点落在中心线同一侧';
                break;
            }
        }

        $run = 1;
        for ($i = 1; $i < count($points); $i++) {
            $run = ($points[$i] > $points[$i - 1]) ? $run + 1 : 1;
            if ($run >= 6) {
                $rules[] = '连续 6 点递增';
                break;
            }
        }
        $run = 1;
        for ($i = 1; $i < count($points); $i++) {
            $run = ($points[$i] < $points[$i - 1]) ? $run + 1 : 1;
            if ($run >= 6) {
                $rules[] = '连续 6 点递减';
                break;
            }
        }

        return $rules;
    }

    private function cp(?float $lsl, ?float $usl, ?float $sigma): ?float
    {
        if ($lsl === null || $usl === null || $sigma === null || $sigma <= 0) {
            return null;
        }

        return ($usl - $lsl) / (6 * $sigma);
    }

    private function cpk(?float $mean, ?float $lsl, ?float $usl, ?float $sigma): ?float
    {
        if ($mean === null || $sigma === null || $sigma <= 0) {
            return null;
        }

        $cpu = $usl !== null ? ($usl - $mean) / (3 * $sigma) : null;
        $cpl = $lsl !== null ? ($mean - $lsl) / (3 * $sigma) : null;

        $candidates = array_filter([$cpu, $cpl], static fn ($v) => $v !== null);

        return $candidates === [] ? null : min($candidates);
    }

    private function outOfSpecCount(array $values, ?float $lsl, ?float $usl): int
    {
        $count = 0;
        foreach ($values as $v) {
            if (($lsl !== null && $v < $lsl) || ($usl !== null && $v > $usl)) {
                $count++;
            }
        }

        return $count;
    }

    private function sampleSd(array $values): ?float
    {
        $n = count($values);
        if ($n < 2) {
            return null;
        }

        $mean = array_sum($values) / $n;
        $sum = 0.0;
        foreach ($values as $v) {
            $sum += ($v - $mean) ** 2;
        }

        return sqrt($sum / ($n - 1));
    }

    private function specOf(array $item): bool
    {
        return $this->numberOrNull($item['min'] ?? null) !== null
            || $this->numberOrNull($item['max'] ?? null) !== null
            || $this->numberOrNull($item['std'] ?? null) !== null;
    }

    private function numberOrNull(mixed $value): ?float
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }

    private function toNumber(string $value): ?float
    {
        $clean = str_replace([',', '，', ' ', '　'], '', trim($value));

        return is_numeric($clean) ? (float) $clean : null;
    }
}
