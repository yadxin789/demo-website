<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers;

use App\Modules\Mes\Models\Shift;
use App\Modules\Mes\Models\ShiftSchedule;
use App\Modules\Mes\Models\User;
use App\Modules\Mes\Services\OrgScope;
use App\Modules\Mes\Services\ShiftService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 排班表（MES P1-06）：按周展示产线 × 班次 × 日期。
 */
class ShiftScheduleController extends Controller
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

        return view('mes::shifts.schedule', [
            'weekStart' => $start,
            'weekEnd' => $end,
            'dates' => $this->shifts->weekDates($start),
            'rows' => $this->shifts->matrix($start),
            'lines' => $this->shifts->lines(),
            'shifts' => Shift::query()->where('is_active', true)->orderBy('start_time')->get(),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'stat' => $this->shifts->weekStats($start, $end),
            'currentShift' => $this->shifts->currentShift(),
            'orgLabel' => $this->scope->label(),
            'orgScoped' => $this->scope->hasScope(),
            'canManage' => auth('mes')->user()?->hasPermissionTo('shift.manage', 'mes') ?? false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        if (! $this->shifts->lineAllowed((int) $data['production_line_id'])) {
            abort(403, '当前组织视角下不能维护该产线排班。');
        }

        $exists = ShiftSchedule::query()
            ->whereDate('schedule_date', $data['schedule_date'])
            ->where('production_line_id', $data['production_line_id'])
            ->where('shift_id', $data['shift_id'])
            ->exists();
        if ($exists) {
            return back()->withErrors(['schedule' => '该产线在这一天已排了这个班次。'])->withInput();
        }

        ShiftSchedule::query()->create($data + [
            'status' => $request->input('status', ShiftService::STATUS_PLANNED),
            'created_by' => (int) auth()->id(),
        ]);

        return redirect()->route('mes.shifts.schedule.index', ['date' => $data['schedule_date']])
            ->with('status', '排班已保存。');
    }

    public function update(Request $request, ShiftSchedule $schedule): RedirectResponse
    {
        if (! $this->shifts->lineAllowed($schedule->production_line_id)) {
            abort(403, '当前组织视角下不能维护该产线排班。');
        }

        $data = $this->validated($request);
        $exists = ShiftSchedule::query()
            ->whereDate('schedule_date', $data['schedule_date'])
            ->where('production_line_id', $data['production_line_id'])
            ->where('shift_id', $data['shift_id'])
            ->whereKeyNot($schedule->id)
            ->exists();
        if ($exists) {
            return back()->withErrors(['schedule' => '该产线在这一天已排了这个班次。'])->withInput();
        }

        $schedule->fill($data + ['status' => $request->input('status', ShiftService::STATUS_PLANNED)])->save();

        return redirect()->route('mes.shifts.schedule.index', ['date' => $schedule->schedule_date->toDateString()])
            ->with('status', '排班已更新。');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'schedule_date' => ['required', 'date'],
            'production_line_id' => ['required', 'integer', 'exists:mes.production_lines,id'],
            'shift_id' => ['required', 'integer', 'exists:mes.shifts,id'],
            'team_name' => ['nullable', 'string', 'max:64'],
            'leader_id' => ['nullable', 'integer', 'exists:mes.users,id'],
            'planned_headcount' => ['nullable', 'integer', 'min:0', 'max:999'],
            'status' => ['nullable', 'in:planned,confirmed'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], [
            'schedule_date' => '排班日期',
            'production_line_id' => '产线',
            'shift_id' => '班次',
            'team_name' => '班组',
            'leader_id' => '负责人',
            'planned_headcount' => '计划人数',
            'status' => '状态',
            'note' => '备注',
        ]);

        $data['planned_headcount'] = (int) ($data['planned_headcount'] ?? 0);
        $data['schedule_date'] = Carbon::parse($data['schedule_date'])->toDateString();

        return $data;
    }
}
