<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\Tooling;
use App\Modules\Mes\Models\ToolingRecord;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * 工装模具 / 夹具 / 量具台账（P1-01）。
 *
 * 建账时若填了周期，默认「今天已校准/已保养」并推算下次到期；
 * 履历登记会同步刷新到期日：校准不合格直接置「已到期」，使用累加达到寿命上限也置「已到期」。
 */
class ToolingService
{
    /**
     * @param  array<string,mixed>  $data
     */
    public function create(array $data): Tooling
    {
        $today = CarbonImmutable::today();

        $tooling = new Tooling();
        $tooling->fill($data);
        $tooling->status = 'active';
        $tooling->life_used = (int) ($data['life_used'] ?? 0);

        if ($tooling->calibration_cycle_days && ! $tooling->last_calibrated_at) {
            $tooling->last_calibrated_at = $today;
        }
        if ($tooling->calibration_cycle_days && $tooling->last_calibrated_at) {
            $tooling->next_calibration_at = $tooling->last_calibrated_at->copy()->addDays((int) $tooling->calibration_cycle_days);
        }
        if ($tooling->maintenance_cycle_days && ! $tooling->last_maintained_at) {
            $tooling->last_maintained_at = $today;
        }
        if ($tooling->maintenance_cycle_days && $tooling->last_maintained_at) {
            $tooling->next_maintenance_at = $tooling->last_maintained_at->copy()->addDays((int) $tooling->maintenance_cycle_days);
        }

        $tooling->save();

        return $tooling;
    }

    /**
     * @param  array<string,mixed>  $data
     */
    public function update(Tooling $tooling, array $data): void
    {
        $tooling->fill($data);

        if ($tooling->calibration_cycle_days && $tooling->last_calibrated_at) {
            $tooling->next_calibration_at = $tooling->last_calibrated_at->copy()->addDays((int) $tooling->calibration_cycle_days);
        }
        if ($tooling->maintenance_cycle_days && $tooling->last_maintained_at) {
            $tooling->next_maintenance_at = $tooling->last_maintained_at->copy()->addDays((int) $tooling->maintenance_cycle_days);
        }

        $tooling->save();
    }

    /**
     * @param  array<string,mixed>  $data
     */
    public function addRecord(Tooling $tooling, array $data, ?int $userId): ToolingRecord
    {
        $type = $data['type'];
        $performedAt = CarbonImmutable::parse($data['performed_at'] ?? 'today');
        $result = $data['result'] ?? 'pass';
        $qty = (int) ($data['qty'] ?? 0);
        $nextDue = null;

        if ($type === 'calibration') {
            if ($tooling->calibration_cycle_days) {
                $nextDue = $performedAt->copy()->addDays((int) $tooling->calibration_cycle_days);
            }
            $tooling->last_calibrated_at = $performedAt;
            $tooling->next_calibration_at = $nextDue;
            $tooling->status = $result === 'fail' ? 'expired' : 'active';
        } elseif ($type === 'maintenance') {
            if ($tooling->maintenance_cycle_days) {
                $nextDue = $performedAt->copy()->addDays((int) $tooling->maintenance_cycle_days);
            }
            $tooling->last_maintained_at = $performedAt;
            $tooling->next_maintenance_at = $nextDue;
            if ($tooling->status === 'expired' && $result === 'pass') {
                $tooling->status = 'active';
            }
        } elseif ($type === 'usage') {
            $tooling->life_used = (int) $tooling->life_used + max(0, $qty);
            if ($tooling->life_limit && $tooling->life_used >= (int) $tooling->life_limit) {
                $tooling->status = 'expired';
            }
        }

        $tooling->save();

        return ToolingRecord::query()->create([
            'tooling_id' => $tooling->id,
            'type' => $type,
            'performed_at' => $performedAt,
            'performed_by' => $userId,
            'result' => $result,
            'qty' => $type === 'usage' ? max(0, $qty) : null,
            'next_due_at' => $nextDue,
            'note' => $data['note'] ?? null,
        ]);
    }

    /**
     * 台账统计。
     *
     * @return array<string,int>
     */
    public function stats(): array
    {
        $all = Tooling::query()->get();

        $lifeWarn = $all->filter(fn (Tooling $t) => $t->isLifeWarning())->count();
        $dueWarn = $all->filter(fn (Tooling $t) => in_array($t->dueState(), ['warn', 'overdue'], true))->count();
        $overdue = $all->filter(fn (Tooling $t) => $t->dueState() === 'overdue')->count();
        $expired = $all->filter(fn (Tooling $t) => $t->status !== 'active')->count();

        return [
            'total' => $all->count(),
            'fixture' => $all->where('category', 'fixture')->count(),
            'mold' => $all->where('category', 'mold')->count(),
            'gauge' => $all->where('category', 'gauge')->count(),
            'life_warn' => $lifeWarn,
            'due_warn' => $dueWarn,
            'overdue' => $overdue,
            'expired' => $expired,
        ];
    }

    /**
     * 需要关注的工装量具（寿命/校准/保养预警），按紧迫度排序。
     *
     * @return Collection<int,Tooling>
     */
    public function attention(): Collection
    {
        return Tooling::query()
            ->with('workCenter:id,code,name')
            ->where('status', '!=', 'scrapped')
            ->get()
            ->filter(fn (Tooling $t) => $t->isLifeWarning() || in_array($t->dueState(), ['warn', 'overdue'], true))
            ->sortBy(fn (Tooling $t) => match ($t->dueState()) {
                'overdue' => 0,
                'warn' => 1,
                default => 2,
            } * 100000 + ($t->dueDays() ?? 999))
            ->values();
    }
}
