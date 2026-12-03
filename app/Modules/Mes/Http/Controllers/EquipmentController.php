<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers;

use App\Modules\Mes\Models\AuditLog;
use App\Modules\Mes\Models\Equipment;
use App\Modules\Mes\Models\EquipmentCheck;
use App\Modules\Mes\Models\EquipmentHealthProfile;
use App\Modules\Mes\Models\EquipmentRepair;
use App\Modules\Mes\Models\WorkCenter;
use App\Modules\Mes\Services\OrgScope;
use App\Modules\Mes\Services\PredictiveMaintenanceService;
use App\Modules\Mes\Services\ReliabilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 设备管理（M5）。
 *
 * 台账 → 每日点检 → 故障报修 → 修复回运行，一条链路。
 * 设备状态与报修状态互相带动：
 *   报修 open/handling → 设备 repairing；修复 fixed/closed → 设备 running。
 */
class EquipmentController extends Controller
{
    public function __construct(
        private readonly ReliabilityService $reliability,
        private readonly PredictiveMaintenanceService $predictive,
        private readonly OrgScope $scope,
    ) {
    }

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $wc = (string) $request->query('work_center', '');
        $q = trim((string) $request->query('q', ''));

        $base = $this->scope->applyEquipments(Equipment::query());

        $equipments = (clone $base)
            ->with(['workCenter:id,code,name'])
            ->withCount(['repairs as open_repairs' => fn ($b) => $b->whereIn('status', ['open', 'handling'])])
            ->when($status !== '', fn ($b) => $b->where('status', $status))
            ->when($wc !== '', fn ($b) => $b->where('work_center_id', (int) $wc))
            ->when($q !== '', function ($b) use ($q) {
                $b->where(function ($inner) use ($q) {
                    $inner->where('code', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%");
                });
            })
            ->orderBy('code')
            ->paginate(20)
            ->withQueryString();

        return view('mes::equipment.index', [
            'equipments' => $equipments,
            'status' => $status,
            'wc' => $wc,
            'q' => $q,
            'centers' => WorkCenter::query()->whereIn('id', $this->scope->centerIds())->orderBy('code')->get(['id', 'code', 'name']),
            'stat' => [
                'total' => (clone $base)->count(),
                'running' => (clone $base)->where('status', 'running')->count(),
                'idle' => (clone $base)->where('status', 'idle')->count(),
                'repairing' => (clone $base)->where('status', 'repairing')->count(),
                'scrapped' => (clone $base)->where('status', 'scrapped')->count(),
                'checked_today' => EquipmentCheck::query()->whereIn('equipment_id', (clone $base)->pluck('id'))
                    ->whereDate('checked_at', now()->toDateString())->distinct('equipment_id')->count('equipment_id'),
            ],
            'orgLabel' => $this->scope->label(),
            'orgScoped' => $this->scope->hasScope(),
        ]);
    }

    /** 设备可靠性：MTBF / MTTR / 可用率 / 停机原因（P0-04） */
    public function reliability(Request $request): View
    {
        $days = max(1, min(365, (int) $request->query('days', 30)));
        $summary = $this->reliability->summary($days);

        return view('mes::equipment.reliability', [
            'rows' => $summary['rows'],
            'totals' => $summary['totals'],
            'reasons' => $summary['reasons'],
            'recent' => $summary['recent'],
            'days' => $summary['days'],
            'from' => $summary['from'],
        ]);
    }

    /** 预测性维护：遥测趋势 / 健康评分 / 越线预测 / 保养建议（P2-02） */
    public function predictive(Request $request): View
    {
        $days = max(7, min(90, (int) $request->query('days', 14)));
        $risk = (string) $request->query('risk', '');
        $wc = (string) $request->query('work_center', '');

        $data = $this->predictive->dashboard($days);
        $allEquipments = $data['rows']->pluck('equipment')->values();
        $rows = $data['rows'];

        if (array_key_exists($risk, PredictiveMaintenanceService::RISK_LABELS)) {
            $rows = $rows->where('risk', $risk)->values();
        }

        if ($wc !== '') {
            $rows = $rows->filter(fn ($row) => (int) $row->equipment->work_center_id === (int) $wc)->values();
        }

        return view('mes::equipment.predictive', [
            'rows' => $rows,
            'summary' => $data['summary'],
            'days' => $data['days'],
            'from' => $data['from'],
            'risk' => $risk,
            'wc' => $wc,
            'riskLabels' => PredictiveMaintenanceService::RISK_LABELS,
            'centers' => WorkCenter::query()->whereIn('id', $this->scope->centerIds())->orderBy('code')->get(['id', 'code', 'name']),
            'allEquipments' => $allEquipments,
            'canManage' => auth('mes')->user()?->hasPermissionTo('equipment.manage', 'mes') ?? false,
            'orgLabel' => $this->scope->label(),
            'orgScoped' => $this->scope->hasScope(),
        ]);
    }

    /** 健康阈值维护：同设备同指标覆盖写入 */
    public function storeHealthProfile(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'equipment_id' => ['required', 'integer', 'exists:mes.equipments,id'],
            'metric' => ['required', 'string', 'max:32', 'regex:/^[a-z0-9_]+$/'],
            'label' => ['required', 'string', 'max:32'],
            'unit' => ['nullable', 'string', 'max:16'],
            'warning_low' => ['nullable', 'numeric'],
            'warning_high' => ['nullable', 'numeric'],
            'alarm_low' => ['nullable', 'numeric'],
            'alarm_high' => ['nullable', 'numeric'],
            'weight' => ['required', 'integer', 'min:1', 'max:5'],
        ], [], [
            'equipment_id' => '设备',
            'metric' => '指标编码',
            'label' => '指标名称',
            'weight' => '权重',
        ]);

        $allowed = $this->scope->applyEquipments(Equipment::query())->whereKey((int) $data['equipment_id'])->exists();
        abort_unless($allowed, 403, '该设备不在当前组织视角内。');

        $equipment = Equipment::query()->findOrFail((int) $data['equipment_id']);

        EquipmentHealthProfile::query()->updateOrCreate(
            ['equipment_id' => $equipment->id, 'metric' => $data['metric']],
            [
                'label' => $data['label'],
                'unit' => $data['unit'] ?? null,
                'warning_low' => $data['warning_low'] ?? null,
                'warning_high' => $data['warning_high'] ?? null,
                'alarm_low' => $data['alarm_low'] ?? null,
                'alarm_high' => $data['alarm_high'] ?? null,
                'weight' => (int) $data['weight'],
                'is_active' => true,
            ]
        );

        AuditLog::record(AuditLog::ACTION_EQUIPMENT_HEALTH, "健康阈值维护：{$equipment->code} / {$data['metric']}", [
            'equipment_id' => $equipment->id,
            'metric' => $data['metric'],
            'warning_high' => $data['warning_high'] ?? null,
            'alarm_high' => $data['alarm_high'] ?? null,
        ]);

        return redirect()->route('mes.equipment.predictive')
            ->with('status', "已保存 {$equipment->code} 的「{$data['label']}」健康阈值。");
    }

    public function show(Equipment $equipment): View
    {
        $equipment->load([
            'workCenter:id,code,name',
            'checks' => fn ($q) => $q->latest('checked_at')->limit(20),
            'checks.checker:id,name',
            'repairs' => fn ($q) => $q->latest('id')->limit(10),
            'repairs.reporter:id,name',
            'repairs.handler:id,name',
        ]);

        return view('mes::equipment.show', [
            'eq' => $equipment,
            'handlers' => \App\Modules\Mes\Models\User::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'centers' => WorkCenter::query()->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    public function update(Request $request, Equipment $equipment): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:64'],
            'work_center_id' => ['required', 'integer', 'exists:mes.work_centers,id'],
            'status' => ['required', 'in:running,idle,repairing,scrapped'],
            'check_cycle_days' => ['required', 'integer', 'min:1', 'max:365'],
            'remark' => ['nullable', 'string', 'max:200'],
        ], [], [
            'name' => '设备名称',
            'work_center_id' => '工作中心',
            'status' => '状态',
            'check_cycle_days' => '点检周期',
        ]);

        $equipment->update($data);

        return redirect()->route('mes.equipment.show', $equipment)
            ->with('status', "设备 {$equipment->code} 资料已更新。");
    }

    /** 每日点检 */
    public function check(Request $request, Equipment $equipment): RedirectResponse
    {
        $data = $request->validate([
            'result' => ['required', 'in:ok,ng'],
            'remark' => ['nullable', 'string', 'max:200'],
        ], [], ['result' => '点检结果']);

        EquipmentCheck::query()->create([
            'equipment_id' => $equipment->id,
            'checked_at' => now(),
            'checker_id' => (int) auth('mes')->id(),
            'result' => $data['result'],
            'remark' => $data['remark'] ?? null,
        ]);

        $equipment->update(['last_check_at' => now()]);

        return redirect()->route('mes.equipment.show', $equipment)
            ->with(
                $data['result'] === 'ok' ? 'status' : 'error',
                $data['result'] === 'ok'
                    ? "设备 {$equipment->code} 点检正常，已记录。"
                    : "设备 {$equipment->code} 点检发现异常，建议立即报修并停机检查。"
            );
    }

    /** 报修：建单并把设备置为维修中 */
    public function repair(Request $request, Equipment $equipment): RedirectResponse
    {
        $data = $request->validate([
            'fault_desc' => ['required', 'string', 'max:200'],
            'downtime_reason' => ['required', 'in:' . implode(',', array_keys(EquipmentRepair::REASONS))],
            'handler_id' => ['nullable', 'integer', 'exists:mes.users,id'],
        ], [], [
            'fault_desc' => '故障描述',
            'downtime_reason' => '停机原因',
        ]);

        $repair = EquipmentRepair::query()->create([
            'equipment_id' => $equipment->id,
            'fault_desc' => $data['fault_desc'],
            'downtime_reason' => $data['downtime_reason'],
            'reported_by' => (int) auth('mes')->id(),
            'handler_id' => $data['handler_id'] ?? null,
            'down_minutes' => 0,
            'downtime_start' => now(),
            'source' => 'manual',
            'status' => 'open',
        ]);

        $equipment->update(['status' => 'repairing']);

        AuditLog::record(AuditLog::ACTION_EQUIPMENT_REPAIR, "设备报修：{$equipment->code}", [
            'equipment_id' => $equipment->id,
            'repair_id' => $repair->id,
            'downtime_reason' => $repair->downtime_reason,
        ]);

        return redirect()->route('mes.equipment.show', $equipment)
            ->with('status', "已报修：{$repair->fault_desc}。设备已置为维修中，修好后在报修记录里点「修复」。");
    }

    /** 报修流转：受理 / 修复 / 关单 */
    public function repairUpdate(Request $request, EquipmentRepair $repair): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:open,handling,fixed,closed'],
            'handler_id' => ['nullable', 'integer', 'exists:mes.users,id'],
            'down_minutes' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'downtime_reason' => ['nullable', 'in:' . implode(',', array_keys(EquipmentRepair::REASONS))],
        ], [], ['status' => '报修状态']);

        $closing = in_array($data['status'], ['fixed', 'closed'], true);
        $end = $closing ? now() : null;
        $downMinutes = $data['down_minutes'] ?? $repair->down_minutes;

        // 修复/关单时若没填停机时长，按「报修时刻 → 现在」自动算
        if ($closing && ($data['down_minutes'] ?? null) === null) {
            $downMinutes = max(0, (int) $repair->created_at?->diffInMinutes($end));
        }

        $repair->update([
            'status' => $data['status'],
            'handler_id' => $data['handler_id'] ?? $repair->handler_id,
            'downtime_reason' => $data['downtime_reason'] ?? $repair->downtime_reason,
            'down_minutes' => $downMinutes,
            'downtime_start' => $repair->downtime_start ?? $repair->created_at,
            'downtime_end' => $end,
            'fixed_at' => $end,
        ]);

        // 修复/关单后设备回到运行；仍有别的未闭环报修则保持维修中
        $stillOpen = EquipmentRepair::query()
            ->where('equipment_id', $repair->equipment_id)
            ->whereIn('status', ['open', 'handling'])
            ->exists();

        if (! $stillOpen) {
            Equipment::query()->whereKey($repair->equipment_id)->update(['status' => 'running']);
        }

        $label = ['open' => '未受理', 'handling' => '处理中', 'fixed' => '已修复', 'closed' => '已关单'][$data['status']] ?? $data['status'];

        return redirect()->route('mes.equipment.show', $repair->equipment_id)
            ->with('status', "报修单已更新为「{$label}」" . ($stillOpen ? '，设备仍有未闭环报修。' : '，设备已恢复运行。'));
    }
}
