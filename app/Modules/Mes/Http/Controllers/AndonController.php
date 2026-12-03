<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers;

use App\Modules\Mes\Models\AndonCall;
use App\Modules\Mes\Models\Equipment;
use App\Modules\Mes\Models\WorkCenter;
use App\Modules\Mes\Models\WorkOrder;
use App\Modules\Mes\Services\AndonService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Andon 安灯看板（P0-06）。
 *
 * 看板 = 异常墙（未闭环）+ 全部呼叫表 + KPI；呼叫后班组长/质检/设备可响应与解决，
 * 超时未响应可升级并推站内通知。页面每 60 秒自动刷新，现场大屏可用。
 */
class AndonController extends Controller
{
    public function __construct(private readonly AndonService $service)
    {
    }

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $source = (string) $request->query('source', '');

        $calls = AndonCall::query()
            ->with(['workOrder:id,order_no', 'equipment:id,code,name', 'workCenter:id,code,name', 'caller:id,name', 'responder:id,name'])
            ->when(array_key_exists($status, AndonCall::STATUSES), fn ($q) => $q->where('status', $status))
            ->when(array_key_exists($source, AndonCall::SOURCES), fn ($q) => $q->where('source_type', $source))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('mes::andon.index', [
            'calls' => $calls,
            'active' => $this->service->activeCalls(),
            'stat' => $this->service->stats(),
            'status' => $status,
            'source' => $source,
            'presetWorkOrder' => (int) $request->query('work_order', 0),
            'presetEquipment' => (int) $request->query('equipment', 0),
            'workOrders' => WorkOrder::query()
                ->whereIn('status', ['draft', 'released', 'in_progress'])
                ->orderByDesc('id')
                ->limit(30)
                ->get(['id', 'order_no', 'product_material_id']),
            'equipments' => Equipment::query()->orderBy('code')->get(['id', 'code', 'name', 'status']),
            'centers' => WorkCenter::query()->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'source_type' => ['required', Rule::in(array_keys(AndonCall::SOURCES))],
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'severity' => ['required', Rule::in(array_keys(AndonCall::SEVERITIES))],
            'station' => ['nullable', 'string', 'max:64'],
            'work_order_id' => ['nullable', 'integer', 'exists:work_orders,id'],
            'equipment_id' => ['nullable', 'integer', 'exists:equipments,id'],
            'work_center_id' => ['nullable', 'integer', 'exists:work_centers,id'],
        ], [], [
            'title' => '异常标题',
            'source_type' => '异常来源',
            'severity' => '严重程度',
        ]);

        $call = $this->service->create($data, auth('mes')->id());

        return redirect()
            ->route('mes.andon.index')
            ->with('status', '已呼叫 ' . $call->call_no . '，等待响应。');
    }

    public function acknowledge(AndonCall $call): RedirectResponse
    {
        $this->service->acknowledge($call, auth('mes')->id());

        return redirect()->route('mes.andon.index')->with('status', $call->call_no . ' 已响应，进入处理中。');
    }

    public function resolve(Request $request, AndonCall $call): RedirectResponse
    {
        $data = $request->validate([
            'resolution' => ['required', 'string', 'max:500'],
        ], [], ['resolution' => '处理结果']);

        $this->service->resolve($call, auth('mes')->id(), trim($data['resolution']));

        return redirect()->route('mes.andon.index')->with('status', $call->call_no . ' 已解决。');
    }

    public function escalate(Request $request, AndonCall $call): RedirectResponse
    {
        $note = trim((string) $request->input('escalation_note', ''));
        $count = $this->service->escalate($call, auth('mes')->id(), $note === '' ? null : $note);

        return redirect()
            ->route('mes.andon.index')
            ->with('status', $call->call_no . ' 已升级到 ' . $call->fresh()->escalation_level . ' 级，已通知 ' . $count . ' 位班组长。');
    }
}
