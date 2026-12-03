<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers;

use App\Modules\Mes\Models\ShiftHandover;
use App\Modules\Mes\Models\ShiftHandoverItem;
use App\Modules\Mes\Models\ShiftSchedule;
use App\Modules\Mes\Services\OrgScope;
use App\Modules\Mes\Services\ShiftService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * 交接班（MES P1-06）：接班前建单、逐项交接、接班班长确认。
 */
class ShiftHandoverController extends Controller
{
    public function __construct(
        private readonly ShiftService $shifts,
        private readonly OrgScope $scope,
    ) {
    }

    public function index(Request $request): View
    {
        $date = $request->string('date')->toString() ?: $this->shifts->localNow()->toDateString();
        $start = $this->shifts->weekStart($date);
        $end = $start->copy()->addDays(6);
        $status = $request->string('status')->toString();

        $handovers = $this->shifts->handoverQuery()
            ->with(['schedule.line.workshop', 'schedule.shift', 'outgoing.shift', 'fromLeader', 'toLeader', 'items', 'confirmer'])
            ->whereHas('schedule', fn ($q) => $q
                ->whereDate('schedule_date', '>=', $start->toDateString())
                ->whereDate('schedule_date', '<=', $end->toDateString()))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->orderByDesc('handover_at')
            ->orderByDesc('id')
            ->get();

        return view('mes::shifts.handovers.index', [
            'weekStart' => $start,
            'weekEnd' => $end,
            'handovers' => $handovers,
            'stat' => $this->shifts->weekStats($start, $end),
            'status' => $status,
            'orgLabel' => $this->scope->label(),
            'orgScoped' => $this->scope->hasScope(),
            'canManage' => auth('mes')->user()?->hasPermissionTo('shift.manage', 'mes') ?? false,
            'canConfirm' => auth('mes')->user()?->hasPermissionTo('shift.confirm', 'mes') ?? false,
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $scheduleId = (int) $request->integer('schedule');
        $schedule = ShiftSchedule::query()->with(['line.workshop', 'shift', 'leader'])->findOrFail($scheduleId);
        if (! $this->shifts->lineAllowed($schedule->production_line_id)) {
            abort(403, '当前组织视角下不能查看该产线交接班。');
        }

        $existing = ShiftHandover::query()->where('schedule_id', $schedule->id)->first();
        if ($existing !== null) {
            return redirect()->route('mes.shifts.handovers.show', $existing);
        }

        return view('mes::shifts.handovers.create', [
            'schedule' => $schedule,
            'outgoing' => $this->shifts->outgoingFor($schedule),
            'snapshot' => $this->shifts->lineSnapshot($schedule->production_line_id),
            'suggestedSummary' => $this->shifts->suggestedSummary($schedule),
            'categories' => ShiftHandoverItem::CATEGORIES,
            'severities' => ShiftHandoverItem::SEVERITIES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'schedule_id' => ['required', 'integer', 'exists:mes.shift_schedules,id'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'issues' => ['nullable', 'string', 'max:2000'],
            'safety_note' => ['nullable', 'string', 'max:1000'],
            'items' => ['nullable', 'array', 'max:20'],
            'items.*.category' => ['nullable', Rule::in(array_keys(ShiftHandoverItem::CATEGORIES))],
            'items.*.title' => ['nullable', 'string', 'max:128'],
            'items.*.detail' => ['nullable', 'string', 'max:500'],
            'items.*.severity' => ['nullable', Rule::in(array_keys(ShiftHandoverItem::SEVERITIES))],
            'items.*.owner' => ['nullable', 'string', 'max:64'],
        ], [], [
            'schedule_id' => '接班排班',
            'summary' => '交接摘要',
            'issues' => '遗留问题',
            'safety_note' => '安全提示',
        ]);

        $schedule = ShiftSchedule::query()->findOrFail((int) $data['schedule_id']);
        if (! $this->shifts->lineAllowed($schedule->production_line_id)) {
            abort(403, '当前组织视角下不能创建该产线交接班。');
        }

        $handover = $this->shifts->createHandover($schedule, $data, (int) auth()->id());

        return redirect()->route('mes.shifts.handovers.show', $handover)
            ->with('status', $handover->wasRecentlyCreated ? '交接班已创建。' : '该排班已有交接单，已打开原单。');
    }

    public function show(ShiftHandover $handover): View
    {
        $handover->load(['schedule.line.workshop.factory', 'schedule.shift', 'schedule.leader', 'outgoing.shift', 'fromLeader', 'toLeader', 'items', 'confirmer']);
        if (! $this->shifts->lineAllowed($handover->schedule->production_line_id)) {
            abort(403, '当前组织视角下不能查看该产线交接班。');
        }

        return view('mes::shifts.handovers.show', [
            'handover' => $handover,
            'itemStat' => $this->shifts->itemStats($handover->id),
            'categories' => ShiftHandoverItem::CATEGORIES,
            'severities' => ShiftHandoverItem::SEVERITIES,
            'canManage' => auth('mes')->user()?->hasPermissionTo('shift.manage', 'mes') ?? false,
            'canConfirm' => auth('mes')->user()?->hasPermissionTo('shift.confirm', 'mes') ?? false,
        ]);
    }

    public function confirm(ShiftHandover $handover): RedirectResponse
    {
        if (! $this->shifts->lineAllowed($handover->schedule->production_line_id)) {
            abort(403, '当前组织视角下不能确认该产线交接班。');
        }

        $this->shifts->confirm($handover, (int) auth()->id());

        return back()->with('status', '交接班已确认。');
    }

    public function storeItem(Request $request, ShiftHandover $handover): RedirectResponse
    {
        if (! $this->shifts->lineAllowed($handover->schedule->production_line_id)) {
            abort(403, '当前组织视角下不能维护该产线交接班。');
        }

        if ($handover->status === 'confirmed') {
            return back()->withErrors(['item' => '已确认的交接班不能新增事项，可在原事项上补充说明。']);
        }

        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(ShiftHandoverItem::CATEGORIES))],
            'title' => ['required', 'string', 'max:128'],
            'detail' => ['nullable', 'string', 'max:500'],
            'severity' => ['required', Rule::in(array_keys(ShiftHandoverItem::SEVERITIES))],
            'owner' => ['nullable', 'string', 'max:64'],
        ], [], [
            'category' => '类别',
            'title' => '事项',
            'detail' => '说明',
            'severity' => '严重程度',
            'owner' => '责任人',
        ]);

        $data['sort'] = (int) $handover->items()->max('sort') + 1;
        $data['status'] = 'open';
        $handover->items()->create($data);

        return back()->with('status', '交接事项已添加。');
    }

    public function toggleItem(ShiftHandover $handover, ShiftHandoverItem $item): RedirectResponse
    {
        if ($item->handover_id !== $handover->id) {
            abort(404);
        }
        if (! $this->shifts->lineAllowed($handover->schedule->production_line_id)) {
            abort(403, '当前组织视角下不能维护该产线交接班。');
        }
        $item->status = $item->status === 'open' ? 'closed' : 'open';
        $item->save();

        return back()->with('status', $item->status === 'closed' ? '事项已闭环。' : '事项已重新打开。');
    }
}
