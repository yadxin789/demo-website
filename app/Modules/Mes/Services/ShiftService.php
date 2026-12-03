<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\AuditLog;
use App\Modules\Mes\Models\Equipment;
use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Models\ProductionLine;
use App\Modules\Mes\Models\Shift;
use App\Modules\Mes\Models\ShiftHandover;
use App\Modules\Mes\Models\ShiftHandoverItem;
use App\Modules\Mes\Models\ShiftSchedule;
use App\Modules\Mes\Models\WorkOrder;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * 排班与交接班（MES P1-06）。
 *
 * 排班按「产线 + 日期 + 班次」唯一；交接单挂在接班排班上，
 * 接班前从上一班次带出系统快照，交接事项逐条闭环。
 */
class ShiftService
{
    public const STATUS_PLANNED = 'planned';

    public const STATUS_CONFIRMED = 'confirmed';

    public function __construct(private readonly OrgScope $scope)
    {
    }

    public function localNow(): Carbon
    {
        return Carbon::now('Asia/Shanghai');
    }

    public function weekStart(?string $date = null): Carbon
    {
        $base = $date ? Carbon::parse($date, 'Asia/Shanghai') : $this->localNow();

        return $base->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
    }

    /** @return array<int, Carbon> */
    public function weekDates(Carbon $start): array
    {
        $dates = [];
        for ($i = 0; $i < 7; $i++) {
            $dates[] = $start->copy()->addDays($i);
        }

        return $dates;
    }

    public function currentShift(): ?Shift
    {
        $now = $this->localNow();
        $minutes = ((int) $now->format('H')) * 60 + (int) $now->format('i');

        return Shift::query()->where('is_active', true)->orderBy('start_time')->get()
            ->first(function (Shift $shift) use ($minutes) {
                $start = $this->minutes($shift->start_time);
                $end = $this->minutes($shift->end_time);

                return $shift->cross_day || $end <= $start
                    ? ($minutes >= $start || $minutes < $end)
                    : ($minutes >= $start && $minutes < $end);
            });
    }

    /** @return array<int, array{line:ProductionLine, shift:Shift, cells:array<int, ShiftSchedule|null>}> */
    public function matrix(Carbon $start): array
    {
        $dates = $this->weekDates($start);
        $lines = $this->lines();
        $shifts = Shift::query()->where('is_active', true)->orderBy('start_time')->get();

        $schedules = $this->scheduleQuery()
            ->with(['shift', 'leader', 'handover'])
            ->whereDate('schedule_date', '>=', $dates[0]->toDateString())
            ->whereDate('schedule_date', '<=', end($dates)->toDateString())
            ->get()
            ->keyBy(fn (ShiftSchedule $s) => $s->production_line_id.'|'.$s->shift_id.'|'.$s->schedule_date->toDateString());

        $rows = [];
        foreach ($lines as $line) {
            foreach ($shifts as $shift) {
                $cells = [];
                foreach ($dates as $date) {
                    $cells[] = $schedules->get($line->id.'|'.$shift->id.'|'.$date->toDateString());
                }
                $rows[] = ['line' => $line, 'shift' => $shift, 'cells' => $cells];
            }
        }

        return $rows;
    }

    /** @return array{schedules:int, confirmed:int, headcount:int, lines:int, handovers:int, pending:int, open_items:int, critical_items:int} */
    public function weekStats(Carbon $start, Carbon $end): array
    {
        $schedules = $this->scheduleQuery()
            ->whereDate('schedule_date', '>=', $start->toDateString())
            ->whereDate('schedule_date', '<=', $end->toDateString());
        $scheduleRows = (clone $schedules)->get(['production_line_id', 'status', 'planned_headcount']);
        $handovers = $this->handoverQuery()->whereHas('schedule', fn (Builder $q) => $q
            ->whereDate('schedule_date', '>=', $start->toDateString())
            ->whereDate('schedule_date', '<=', $end->toDateString()));

        return [
            'schedules' => $scheduleRows->count(),
            'confirmed' => $scheduleRows->where('status', self::STATUS_CONFIRMED)->count(),
            'headcount' => (int) $scheduleRows->sum('planned_headcount'),
            'lines' => $scheduleRows->pluck('production_line_id')->unique()->count(),
            'handovers' => (clone $handovers)->count(),
            'pending' => (clone $handovers)->where('status', 'pending')->count(),
            'open_items' => ShiftHandoverItem::query()
                ->where('status', 'open')
                ->whereHas('handover.schedule', fn (Builder $q) => $q
                    ->whereDate('schedule_date', '>=', $start->toDateString())
                    ->whereDate('schedule_date', '<=', $end->toDateString()))
                ->count(),
            'critical_items' => ShiftHandoverItem::query()
                ->where('status', 'open')->where('severity', 'critical')
                ->whereHas('handover.schedule', fn (Builder $q) => $q
                    ->whereDate('schedule_date', '>=', $start->toDateString())
                    ->whereDate('schedule_date', '<=', $end->toDateString()))
                ->count(),
        ];
    }

    public function outgoingFor(ShiftSchedule $schedule): ?ShiftSchedule
    {
        $currentStart = $schedule->shift ? $this->minutes($schedule->shift->start_time) : 0;
        $sameDay = ShiftSchedule::query()
            ->with('shift')
            ->where('production_line_id', $schedule->production_line_id)
            ->whereDate('schedule_date', $schedule->schedule_date)
            ->whereKeyNot($schedule->id)
            ->get()
            ->filter(fn (ShiftSchedule $s) => $s->shift && $this->minutes($s->shift->start_time) < $currentStart)
            ->sortByDesc(fn (ShiftSchedule $s) => $this->minutes($s->shift->start_time))
            ->first();

        if ($sameDay !== null) {
            return $sameDay;
        }

        return ShiftSchedule::query()
            ->with('shift')
            ->where('production_line_id', $schedule->production_line_id)
            ->whereDate('schedule_date', '<', $schedule->schedule_date)
            ->orderByDesc('schedule_date')
            ->orderByDesc('shift_id')
            ->first();
    }

    /** @return array{orders:int, equipments:int, inspections:int} */
    public function lineSnapshot(int $lineId): array
    {
        return [
            'orders' => WorkOrder::query()
                ->whereIn('status', ['released', 'in_progress'])
                ->whereHas('operations.workCenter', fn (Builder $q) => $q->where('line_id', $lineId))
                ->count(),
            'equipments' => Equipment::query()->whereHas('workCenter', fn (Builder $q) => $q->where('line_id', $lineId))->count(),
            'inspections' => Inspection::query()
                ->whereNull('result')
                ->whereHas('operation.workCenter', fn (Builder $q) => $q->where('line_id', $lineId))
                ->count(),
        ];
    }

    public function suggestedSummary(ShiftSchedule $schedule): string
    {
        $snapshot = $this->lineSnapshot($schedule->production_line_id);
        $outgoing = $this->outgoingFor($schedule);

        return sprintf(
            '%s 接班：上一班%s，本线在制工单 %d 张、设备 %d 台、待检 %d 单。',
            $schedule->shift?->name ?? '本班',
            $outgoing?->shift?->name ?? '无排班',
            $snapshot['orders'],
            $snapshot['equipments'],
            $snapshot['inspections'],
        );
    }

    /** @param array<string, mixed> $data */
    public function createHandover(ShiftSchedule $schedule, array $data, int $userId): ShiftHandover
    {
        $existing = ShiftHandover::query()->where('schedule_id', $schedule->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        $outgoing = $this->outgoingFor($schedule);
        $handover = ShiftHandover::query()->create([
            'schedule_id' => $schedule->id,
            'outgoing_schedule_id' => $outgoing?->id,
            'handover_at' => $data['handover_at'] ?? $this->localNow()->format('Y-m-d H:i:s'),
            'from_leader_id' => $outgoing?->leader_id,
            'to_leader_id' => $schedule->leader_id,
            'status' => 'pending',
            'summary' => $data['summary'] ?? $this->suggestedSummary($schedule),
            'issues' => $data['issues'] ?? null,
            'safety_note' => $data['safety_note'] ?? null,
        ]);

        $items = $data['items'] ?? [];
        $sort = 0;
        foreach ($items as $item) {
            $title = trim((string) ($item['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            ShiftHandoverItem::query()->create([
                'handover_id' => $handover->id,
                'category' => $item['category'] ?? 'production',
                'title' => $title,
                'detail' => $item['detail'] ?? null,
                'severity' => $item['severity'] ?? 'normal',
                'status' => 'open',
                'owner' => $item['owner'] ?? null,
                'sort' => $sort++,
            ]);
        }

        AuditLog::record(AuditLog::ACTION_SHIFT_HANDOVER, "创建交接单：{$schedule->label}", [
            'handover_id' => $handover->id,
            'schedule_id' => $schedule->id,
            'items' => $sort,
        ]);

        return $handover;
    }

    public function confirm(ShiftHandover $handover, int $userId): void
    {
        if ($handover->status === 'confirmed') {
            return;
        }

        $handover->fill([
            'status' => 'confirmed',
            'confirmed_at' => $this->localNow()->format('Y-m-d H:i:s'),
            'confirmed_by' => $userId,
        ])->save();

        AuditLog::record(AuditLog::ACTION_SHIFT_CONFIRM, "接班确认：交接单 #{$handover->id}", [
            'handover_id' => $handover->id,
            'schedule_id' => $handover->schedule_id,
        ]);
    }

    public function itemStats(?int $handoverId = null): array
    {
        $query = ShiftHandoverItem::query();
        if ($handoverId !== null) {
            $query->where('handover_id', $handoverId);
        }

        return [
            'total' => (clone $query)->count(),
            'open' => (clone $query)->where('status', 'open')->count(),
            'critical' => (clone $query)->where('status', 'open')->where('severity', 'critical')->count(),
        ];
    }

    public function scheduleQuery(): Builder
    {
        $query = ShiftSchedule::query();
        if ($this->scope->hasScope()) {
            $query->whereIn('production_line_id', $this->scope->lineIds());
        }

        return $query;
    }

    public function handoverQuery(): Builder
    {
        $query = ShiftHandover::query();
        if ($this->scope->hasScope()) {
            $query->whereHas('schedule', fn (Builder $q) => $q->whereIn('production_line_id', $this->scope->lineIds()));
        }

        return $query;
    }

    public function lines()
    {
        $query = ProductionLine::query()->with('workshop.factory')->where('status', 'active');
        if ($this->scope->hasScope()) {
            $query->whereIn('id', $this->scope->lineIds());
        }

        return $query->orderBy('workshop_id')->orderBy('sort')->orderBy('id')->get();
    }

    public function lineAllowed(int $lineId): bool
    {
        return ! $this->scope->hasScope() || in_array($lineId, $this->scope->lineIds(), true);
    }

    private function minutes(string $time): int
    {
        [$hour, $minute] = array_pad(explode(':', $time), 2, '0');

        return ((int) $hour) * 60 + (int) $minute;
    }
}
