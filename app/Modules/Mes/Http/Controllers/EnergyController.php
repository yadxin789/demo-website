<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers;

use App\Modules\Mes\Models\AuditLog;
use App\Modules\Mes\Models\EnergyMeter;
use App\Modules\Mes\Models\EnergyReading;
use App\Modules\Mes\Models\EnvironmentReading;
use App\Modules\Mes\Services\EnergyService;
use App\Modules\Mes\Services\OrgScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * 能源与环境监控（P2-01）。
 *
 * 一个总览页同时承载能耗（水/电/气/压缩空气）与车间环境（温湿度/洁净度）。
 * 数据来源：IoT 网关 POST /api/mes/v1/energy/readings、/environment/readings，
 * 或本页手工补录；页面只读汇总，不直接改设备或工单状态。
 */
class EnergyController extends Controller
{
    public function __construct(
        private readonly EnergyService $energy,
        private readonly OrgScope $scope,
    ) {
    }

    public function index(Request $request): View
    {
        $days = max(1, min(90, (int) $request->query('days', 7)));
        $dashboard = $this->energy->dashboard($days, $this->scope);
        $environment = $this->energy->environmentSummary($this->scope);
        $canManage = auth('mes')->user()?->hasPermissionTo('energy.manage', 'mes') ?? false;

        return view('mes::energy.index', [
            'dashboard' => $dashboard,
            'environment' => $environment,
            'days' => $days,
            'canManage' => $canManage,
            'orgLabel' => $this->scope->label(),
            'orgScoped' => $this->scope->hasScope(),
        ]);
    }

    public function storeReading(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'meter_code' => ['required', 'string', 'exists:mes.energy_meters,code'],
            'reading_value' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'reading_at' => ['required', 'date', 'before_or_equal:now'],
            'note' => ['nullable', 'string', 'max:200'],
        ], [], [
            'meter_code' => '能耗表',
            'reading_value' => '表计读数',
            'reading_at' => '读数时间',
            'note' => '备注',
        ]);

        $result = $this->energy->ingestEnergy([[
            'meter_code' => $data['meter_code'],
            'reading_value' => $data['reading_value'],
            'reading_at' => $data['reading_at'],
            'note' => $data['note'] ?? null,
            'source' => 'manual',
        ]], 'manual');

        if ($result['errors'] !== []) {
            return back()->withInput()->withErrors(['reading_value' => $result['errors'][0]]);
        }

        $meterId = (int) EnergyMeter::query()->where('code', $data['meter_code'])->value('id');
        $reading = EnergyReading::query()
            ->where('meter_id', $meterId)
            ->where('reading_at', Carbon::parse($data['reading_at']))
            ->latest('id')
            ->first();
        AuditLog::record(AuditLog::ACTION_ENERGY_READING, "手工能耗读数：{$data['meter_code']} / {$data['reading_value']}", [
            'meter_code' => $data['meter_code'],
            'reading_value' => (float) $data['reading_value'],
            'reading_at' => $data['reading_at'],
            'consumption' => (float) ($reading?->consumption ?? 0),
        ]);

        return back()->with('status', sprintf(
            '已记录 %s 读数 %s；本次区间消费 %s。',
            $data['meter_code'],
            $data['reading_value'],
            rtrim(rtrim(number_format((float) ($reading?->consumption ?? 0), 3, '.', ''), '0'), '.')
        ));
    }

    public function storeEnvironment(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'sensor_code' => ['required', 'string', 'exists:mes.environment_sensors,code'],
            'temperature' => ['required', 'numeric', 'between:-40,80'],
            'humidity' => ['required', 'numeric', 'between:0,100'],
            'particle_count' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'reading_at' => ['required', 'date', 'before_or_equal:now'],
            'note' => ['nullable', 'string', 'max:200'],
        ], [], [
            'sensor_code' => '环境传感器',
            'temperature' => '温度',
            'humidity' => '湿度',
            'particle_count' => '粒子数',
            'reading_at' => '读数时间',
            'note' => '备注',
        ]);

        $result = $this->energy->ingestEnvironment([[
            'sensor_code' => $data['sensor_code'],
            'temperature' => $data['temperature'],
            'humidity' => $data['humidity'],
            'particle_count' => $data['particle_count'] ?? null,
            'reading_at' => $data['reading_at'],
            'note' => $data['note'] ?? null,
            'source' => 'manual',
        ]], 'manual');

        if ($result['errors'] !== []) {
            return back()->withInput()->withErrors(['temperature' => $result['errors'][0]]);
        }

        $sensorId = (int) \App\Modules\Mes\Models\EnvironmentSensor::query()->where('code', $data['sensor_code'])->value('id');
        $reading = EnvironmentReading::query()
            ->where('sensor_id', $sensorId)
            ->where('reading_at', Carbon::parse($data['reading_at']))
            ->latest('id')
            ->first();
        AuditLog::record(AuditLog::ACTION_ENVIRONMENT_READING, "手工环境读数：{$data['sensor_code']} / {$reading?->status}", [
            'sensor_code' => $data['sensor_code'],
            'temperature' => (float) $data['temperature'],
            'humidity' => (float) $data['humidity'],
            'particle_count' => $data['particle_count'] ?? null,
            'status' => $reading?->status,
        ]);

        return back()->with('status', sprintf(
            '已记录 %s：温度 %s℃ / 湿度 %s%% / 判定 %s。',
            $data['sensor_code'],
            $data['temperature'],
            $data['humidity'],
            EnergyService::STATUS_LABELS[$reading?->status ?? 'normal'] ?? '正常'
        ));
    }
}
