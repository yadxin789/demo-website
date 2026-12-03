<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\EnergyMeter;
use App\Modules\Mes\Models\EnergyReading;
use App\Modules\Mes\Models\EnvironmentReading;
use App\Modules\Mes\Models\EnvironmentSensor;
use App\Modules\Mes\Models\ProductionReport;
use Illuminate\Support\Carbon;

/**
 * 能源与环境监控服务（P2-01）。
 *
 * 只做能耗/环境数据的汇总、阈值判定与读数落库；不参与工单、质量、设备业务状态。
 * 组织视角通过工作中心归属过滤，保持与设备/工单同一套口径。
 */
class EnergyService
{
    public const TYPE_LABELS = [
        'electricity' => '电力',
        'water' => '自来水',
        'gas' => '天然气',
        'compressed_air' => '压缩空气',
    ];

    public const STATUS_LABELS = [
        'normal' => '正常',
        'warning' => '预警',
        'alarm' => '报警',
    ];

    public function meters(OrgScope $scope): \Illuminate\Database\Eloquent\Builder
    {
        return EnergyMeter::query()
            ->when($scope->hasScope(), fn ($q) => $q->whereIn('work_center_id', $scope->centerIds()));
    }

    public function sensors(OrgScope $scope): \Illuminate\Database\Eloquent\Builder
    {
        return EnvironmentSensor::query()
            ->when($scope->hasScope(), fn ($q) => $q->whereIn('work_center_id', $scope->centerIds()));
    }

    /**
     * 能耗总览。
     *
     * @return array<string, mixed>
     */
    public function dashboard(int $days, OrgScope $scope): array
    {
        $days = max(1, min(90, $days));
        $start = now()->subDays($days - 1)->startOfDay();
        $end = now();

        $meters = $this->meters($scope)
            ->with(['workCenter:id,code,name', 'latestReading'])
            ->orderBy('type')
            ->orderBy('code')
            ->get();

        $meterIds = $meters->pluck('id')->all();
        $readings = EnergyReading::query()
            ->whereIn('meter_id', $meterIds)
            ->whereBetween('reading_at', [$start, $end])
            ->get();

        $monthStart = now()->startOfMonth();
        $monthReadings = EnergyReading::query()
            ->whereIn('meter_id', $meterIds)
            ->where('reading_at', '>=', $monthStart)
            ->get();

        $todayStart = now()->startOfDay();
        $rows = [];
        $typeTotals = [];
        foreach (self::TYPE_LABELS as $type => $label) {
            $typeTotals[$type] = ['type' => $type, 'label' => $label, 'consumption' => 0.0, 'cost' => 0.0, 'unit' => ''];
        }

        foreach ($meters as $meter) {
            $mine = $readings->where('meter_id', $meter->id);
            $today = $mine->where('reading_at', '>=', $todayStart);
            $month = $monthReadings->where('meter_id', $meter->id);
            $periodCons = (float) $mine->sum('consumption');
            $cost = $periodCons * (float) $meter->rate;
            $todayCons = (float) $today->sum('consumption');
            $monthCons = (float) $month->sum('consumption');
            $quota = $meter->monthly_quota === null ? null : (float) $meter->monthly_quota;
            $pct = $quota && $quota > 0 ? $monthCons / $quota * 100 : null;
            $quotaStatus = $pct === null ? 'ok' : ($pct >= 100 ? 'over' : ($pct >= 90 ? 'near' : 'ok'));

            if (isset($typeTotals[$meter->type])) {
                $typeTotals[$meter->type]['consumption'] += $periodCons;
                $typeTotals[$meter->type]['cost'] += $cost;
                $typeTotals[$meter->type]['unit'] = $meter->unit;
            }

            $rows[] = [
                'id' => $meter->id,
                'code' => $meter->code,
                'name' => $meter->name,
                'type' => $meter->type,
                'type_label' => self::TYPE_LABELS[$meter->type] ?? $meter->type,
                'unit' => $meter->unit,
                'work_center' => $meter->workCenter?->name,
                'work_center_code' => $meter->workCenter?->code,
                'rate' => (float) $meter->rate,
                'latest_value' => $meter->latestReading ? (float) $meter->latestReading->reading_value : null,
                'latest_at' => $meter->latestReading?->reading_at,
                'period_consumption' => $periodCons,
                'today_consumption' => $todayCons,
                'month_consumption' => $monthCons,
                'month_cost' => $monthCons * (float) $meter->rate,
                'quota' => $quota,
                'quota_pct' => $pct,
                'quota_status' => $quotaStatus,
                'is_active' => (bool) $meter->is_active,
            ];
        }

        $daily = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $start->copy()->addDays($i);
            $dayReadings = $readings->filter(fn (EnergyReading $r) => $r->reading_at?->toDateString() === $day->toDateString());
            $dayCost = 0.0;
            $dayElectric = 0.0;
            foreach ($dayReadings as $r) {
                $meter = $meters->firstWhere('id', $r->meter_id);
                if ($meter === null) {
                    continue;
                }
                $dayCost += (float) $r->consumption * (float) $meter->rate;
                if ($meter->type === 'electricity') {
                    $dayElectric += (float) $r->consumption;
                }
            }
            $daily[] = [
                'date' => $day->toDateString(),
                'label' => $day->format('m-d'),
                'cost' => $dayCost,
                'electricity' => $dayElectric,
            ];
        }

        $output = (float) ProductionReport::query()
            ->whereBetween('reported_at', [$start, $end])
            ->when($scope->hasScope(), fn ($q) => $q->whereHas(
                'operation.workCenter',
                fn ($w) => $w->whereIn('id', $scope->centerIds())
            ))
            ->sum('ok_qty');

        $todayReadings = $readings->where('reading_at', '>=', $todayStart);
        $todayElectric = 0.0;
        $todayCost = 0.0;
        foreach ($todayReadings as $r) {
            $meter = $meters->firstWhere('id', $r->meter_id);
            if ($meter === null) {
                continue;
            }
            $todayCost += (float) $r->consumption * (float) $meter->rate;
            if ($meter->type === 'electricity') {
                $todayElectric += (float) $r->consumption;
            }
        }

        $periodElectric = (float) ($typeTotals['electricity']['consumption'] ?? 0);
        $unitEnergy = $output > 0 ? $periodElectric / $output : null;

        return [
            'days' => $days,
            'start' => $start,
            'end' => $end,
            'rows' => $rows,
            'type_totals' => array_values($typeTotals),
            'daily' => $daily,
            'stats' => [
                'today_electricity' => $todayElectric,
                'today_cost' => $todayCost,
                'period_cost' => array_sum(array_column($typeTotals, 'cost')),
                'unit_energy' => $unitEnergy,
                'output' => $output,
                'meters' => $meters->count(),
                'active_meters' => $meters->where('is_active', true)->count(),
                'quota_alerts' => count(array_filter($rows, fn ($r) => $r['quota_status'] !== 'ok')),
            ],
        ];
    }

    /**
     * 环境监测总览。
     *
     * @return array<string, mixed>
     */
    public function environmentSummary(OrgScope $scope): array
    {
        $sensors = $this->sensors($scope)
            ->with(['workCenter:id,code,name', 'latestReading'])
            ->orderBy('zone')
            ->orderBy('code')
            ->get();

        $sensorIds = $sensors->pluck('id')->all();
        $recent = EnvironmentReading::query()
            ->whereIn('sensor_id', $sensorIds)
            ->where('reading_at', '>=', now()->subDay())
            ->get();

        $rows = [];
        foreach ($sensors as $sensor) {
            $mine = $recent->where('sensor_id', $sensor->id);
            $latest = $sensor->latestReading;
            $rows[] = [
                'id' => $sensor->id,
                'code' => $sensor->code,
                'name' => $sensor->name,
                'zone' => $sensor->zone,
                'work_center' => $sensor->workCenter?->name,
                'temp_min' => (float) $sensor->temp_min,
                'temp_max' => (float) $sensor->temp_max,
                'humidity_min' => (float) $sensor->humidity_min,
                'humidity_max' => (float) $sensor->humidity_max,
                'particle_limit' => $sensor->particle_limit,
                'is_active' => (bool) $sensor->is_active,
                'latest' => $latest ? [
                    'temperature' => (float) $latest->temperature,
                    'humidity' => (float) $latest->humidity,
                    'particle_count' => $latest->particle_count,
                    'status' => $latest->status,
                    'status_label' => self::STATUS_LABELS[$latest->status] ?? $latest->status,
                    'reading_at' => $latest->reading_at,
                ] : null,
                'temp_range' => $mine->isEmpty() ? null : [(float) $mine->min('temperature'), (float) $mine->max('temperature')],
                'humidity_range' => $mine->isEmpty() ? null : [(float) $mine->min('humidity'), (float) $mine->max('humidity')],
                'abnormal_24h' => $mine->whereIn('status', ['warning', 'alarm'])->count(),
            ];
        }

        $latestRows = array_values(array_filter(array_column($rows, 'latest')));
        $avgTemp = $latestRows === [] ? null : array_sum(array_column($latestRows, 'temperature')) / count($latestRows);
        $avgHum = $latestRows === [] ? null : array_sum(array_column($latestRows, 'humidity')) / count($latestRows);

        return [
            'rows' => $rows,
            'stats' => [
                'sensors' => $sensors->count(),
                'active_sensors' => $sensors->where('is_active', true)->count(),
                'abnormal_24h' => (int) $recent->whereIn('status', ['warning', 'alarm'])->count(),
                'alarm_24h' => (int) $recent->where('status', 'alarm')->count(),
                'avg_temp' => $avgTemp,
                'avg_humidity' => $avgHum,
            ],
        ];
    }

    /**
     * 能耗读数落库（IoT / 手工共用）。
     *
     * 传入 items 每项：meter_code、reading_value、reading_at、external_ref、note、source。
     * 返回 accepted / duplicated / errors；errors 用于控制器统一 422。
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{accepted:int, duplicated:int, errors:array<int, string>}
     */
    public function ingestEnergy(array $items, string $defaultSource = 'iot'): array
    {
        $accepted = 0;
        $duplicated = 0;
        $errors = [];
        $meters = EnergyMeter::query()->whereIn('code', array_column($items, 'meter_code'))->get()->keyBy('code');

        foreach ($items as $item) {
            $code = (string) ($item['meter_code'] ?? '');
            $meter = $meters->get($code);
            if ($meter === null) {
                $errors[] = "能耗表 {$code} 不存在。";

                continue;
            }
            if (! $meter->is_active) {
                $errors[] = "能耗表 {$code} 已停用。";

                continue;
            }

            $externalRef = trim((string) ($item['external_ref'] ?? '')) ?: null;
            if ($externalRef !== null && EnergyReading::query()->where('external_ref', $externalRef)->exists()) {
                $duplicated++;

                continue;
            }

            $at = isset($item['reading_at']) ? Carbon::parse($item['reading_at']) : now();
            $value = (float) $item['reading_value'];
            $last = EnergyReading::query()
                ->where('meter_id', $meter->id)
                ->where('reading_at', '<', $at)
                ->orderByDesc('reading_at')
                ->orderByDesc('id')
                ->first();
            $consumption = $last === null ? 0.0 : max(0.0, $value - (float) $last->reading_value);

            $reading = EnergyReading::create([
                'meter_id' => $meter->id,
                'reading_at' => $at,
                'reading_value' => $value,
                'consumption' => $consumption,
                'source' => $item['source'] ?? $defaultSource,
                'external_ref' => $externalRef,
                'note' => $item['note'] ?? null,
            ]);

            $this->recalculateEnergyAfter($meter->id, $reading);
            $accepted++;
        }

        return ['accepted' => $accepted, 'duplicated' => $duplicated, 'errors' => $errors];
    }

    /**
     * 环境读数落库。
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{accepted:int, duplicated:int, errors:array<int, string>}
     */
    public function ingestEnvironment(array $items, string $defaultSource = 'iot'): array
    {
        $accepted = 0;
        $duplicated = 0;
        $errors = [];
        $sensors = EnvironmentSensor::query()->whereIn('code', array_column($items, 'sensor_code'))->get()->keyBy('code');

        foreach ($items as $item) {
            $code = (string) ($item['sensor_code'] ?? '');
            $sensor = $sensors->get($code);
            if ($sensor === null) {
                $errors[] = "环境传感器 {$code} 不存在。";

                continue;
            }
            if (! $sensor->is_active) {
                $errors[] = "环境传感器 {$code} 已停用。";

                continue;
            }

            $externalRef = trim((string) ($item['external_ref'] ?? '')) ?: null;
            if ($externalRef !== null && EnvironmentReading::query()->where('external_ref', $externalRef)->exists()) {
                $duplicated++;

                continue;
            }

            $temp = (float) $item['temperature'];
            $humidity = (float) $item['humidity'];
            $particle = isset($item['particle_count']) ? (int) $item['particle_count'] : null;

            EnvironmentReading::create([
                'sensor_id' => $sensor->id,
                'reading_at' => isset($item['reading_at']) ? Carbon::parse($item['reading_at']) : now(),
                'temperature' => $temp,
                'humidity' => $humidity,
                'particle_count' => $particle,
                'status' => self::classifyEnvironment($sensor, $temp, $humidity, $particle),
                'source' => $item['source'] ?? $defaultSource,
                'external_ref' => $externalRef,
                'note' => $item['note'] ?? null,
            ]);
            $accepted++;
        }

        return ['accepted' => $accepted, 'duplicated' => $duplicated, 'errors' => $errors];
    }

    /** 环境读数阈值分级：超出阈值=预警，超出更多或粒子超 1.2 倍=报警。 */
    public static function classifyEnvironment(EnvironmentSensor $sensor, float $temp, float $humidity, ?int $particle): string
    {
        $tempMin = (float) $sensor->temp_min;
        $tempMax = (float) $sensor->temp_max;
        $humMin = (float) $sensor->humidity_min;
        $humMax = (float) $sensor->humidity_max;
        $particleLimit = $sensor->particle_limit;

        $alarm = $temp > $tempMax + 2 || $temp < $tempMin - 2
            || $humidity > $humMax + 10 || $humidity < $humMin - 10
            || ($particleLimit !== null && $particle !== null && $particle > (int) $particleLimit * 1.2);

        if ($alarm) {
            return 'alarm';
        }

        if ($temp < $tempMin || $temp > $tempMax
            || $humidity < $humMin || $humidity > $humMax
            || ($particleLimit !== null && $particle !== null && $particle > (int) $particleLimit)) {
            return 'warning';
        }

        return 'normal';
    }

    /** @return array<int, array<string, mixed>> */
    public function apiMeters(): array
    {
        return EnergyMeter::query()->with(['workCenter:id,code,name', 'latestReading'])->orderBy('code')->get()->map(function (EnergyMeter $meter) {
            $monthStart = now()->startOfMonth();
            $monthCons = (float) EnergyReading::query()
                ->where('meter_id', $meter->id)
                ->where('reading_at', '>=', $monthStart)
                ->sum('consumption');

            return [
                'code' => $meter->code,
                'name' => $meter->name,
                'type' => $meter->type,
                'unit' => $meter->unit,
                'work_center' => $meter->workCenter?->code,
                'rate' => (float) $meter->rate,
                'monthly_quota' => $meter->monthly_quota === null ? null : (float) $meter->monthly_quota,
                'month_consumption' => $monthCons,
                'latest_value' => $meter->latestReading ? (float) $meter->latestReading->reading_value : null,
                'latest_at' => $meter->latestReading?->reading_at?->toIso8601String(),
                'is_active' => (bool) $meter->is_active,
            ];
        })->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function apiSensors(): array
    {
        return EnvironmentSensor::query()->with(['workCenter:id,code,name', 'latestReading'])->orderBy('code')->get()->map(function (EnvironmentSensor $sensor) {
            $latest = $sensor->latestReading;

            return [
                'code' => $sensor->code,
                'name' => $sensor->name,
                'zone' => $sensor->zone,
                'work_center' => $sensor->workCenter?->code,
                'temp_min' => (float) $sensor->temp_min,
                'temp_max' => (float) $sensor->temp_max,
                'humidity_min' => (float) $sensor->humidity_min,
                'humidity_max' => (float) $sensor->humidity_max,
                'particle_limit' => $sensor->particle_limit,
                'latest' => $latest === null ? null : [
                    'temperature' => (float) $latest->temperature,
                    'humidity' => (float) $latest->humidity,
                    'particle_count' => $latest->particle_count,
                    'status' => $latest->status,
                    'reading_at' => $latest->reading_at?->toIso8601String(),
                ],
                'is_active' => (bool) $sensor->is_active,
            ];
        })->all();
    }

    /** 插入历史读数后，重算该表后续读数区间消费，保证累计链一致。 */
    private function recalculateEnergyAfter(int $meterId, EnergyReading $anchor): void
    {
        $prev = (float) $anchor->reading_value;
        $later = EnergyReading::query()
            ->where('meter_id', $meterId)
            ->where('reading_at', '>', $anchor->reading_at)
            ->orderBy('reading_at')
            ->orderBy('id')
            ->get();

        foreach ($later as $reading) {
            $consumption = max(0.0, (float) $reading->reading_value - $prev);
            if (abs((float) $reading->consumption - $consumption) > 0.00001) {
                $reading->consumption = $consumption;
                $reading->save();
            }
            $prev = (float) $reading->reading_value;
        }
    }
}
