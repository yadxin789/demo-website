<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tooling 工装 / 模具 / 夹具 / 量具（MES，P1-01）。
 *
 * 三类共用一张台账：fixture 夹具、mold 模具按寿命（模次）管理；gauge 量具按校准周期管理；
 * 保养周期对三类都适用。预警：寿命 ≥80%、校准/保养到期 ≤14 天、已超期。
 */
class Tooling extends BaseModel
{
    public const CATEGORIES = [
        'fixture' => '夹具',
        'mold' => '模具',
        'gauge' => '量具',
    ];

    public const STATUSES = [
        'active' => '正常',
        'expired' => '已到期',
        'scrapped' => '已报废',
    ];

    public const RECORD_TYPES = [
        'calibration' => '校准',
        'maintenance' => '保养',
        'usage' => '使用（累加模次）',
        'repair' => '维修',
    ];

    public const RESULTS = [
        'pass' => '合格',
        'fail' => '不合格',
    ];

    /** 到期预警窗口（天） */
    public const DUE_WARN_DAYS = 14;

    /** 寿命预警阈值（%） */
    public const LIFE_WARN_PERCENT = 80;

    protected $fillable = [
        'code', 'name', 'category', 'spec', 'work_center_id', 'location', 'keeper', 'status',
        'life_limit', 'life_used', 'life_unit',
        'calibration_cycle_days', 'last_calibrated_at', 'next_calibration_at', 'certificate_no',
        'maintenance_cycle_days', 'last_maintained_at', 'next_maintenance_at',
        'remark', 'source',
    ];

    protected $casts = [
        'last_calibrated_at' => 'date',
        'next_calibration_at' => 'date',
        'last_maintained_at' => 'date',
        'next_maintenance_at' => 'date',
        'life_limit' => 'integer',
        'life_used' => 'integer',
    ];

    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class);
    }

    public function records(): HasMany
    {
        return $this->hasMany(ToolingRecord::class)->latest('performed_at')->latest('id');
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** 寿命使用百分比；无量程返回 null */
    public function lifePercent(): ?float
    {
        if (! $this->life_limit || $this->life_limit <= 0) {
            return null;
        }

        return round(($this->life_used / $this->life_limit) * 100, 1);
    }

    public function isLifeWarning(): bool
    {
        $pct = $this->lifePercent();

        return $this->status !== 'scrapped' && $pct !== null && $pct >= self::LIFE_WARN_PERCENT;
    }

    public function lifeLabel(): string
    {
        if ($this->lifePercent() === null) {
            return '—';
        }

        $unit = $this->life_unit === 'days' ? '天' : '模次';

        return $this->life_used . ' / ' . $this->life_limit . ' ' . $unit . '（' . $this->lifePercent() . '%）';
    }

    /** 下一个到期日：校准与保养取最近 */
    public function nextDueAt(): mixed
    {
        $dates = array_filter([$this->next_calibration_at, $this->next_maintenance_at]);

        if ($dates === []) {
            return null;
        }

        usort($dates, fn ($a, $b) => $a->timestamp <=> $b->timestamp);

        return $dates[0];
    }

    /** 相对今天的天数：负数=已超期 */
    public function dueDays(): ?int
    {
        $due = $this->nextDueAt();

        return $due ? (int) now()->startOfDay()->diffInDays($due->copy()->startOfDay(), false) : null;
    }

    /** ok / warn / overdue / none */
    public function dueState(): string
    {
        $days = $this->dueDays();

        if ($days === null) {
            return 'none';
        }
        if ($days < 0) {
            return 'overdue';
        }
        if ($days <= self::DUE_WARN_DAYS) {
            return 'warn';
        }

        return 'ok';
    }

    public function dueLabel(): string
    {
        $days = $this->dueDays();
        if ($days === null) {
            return '不适用';
        }
        if ($days < 0) {
            return '已超期 ' . abs($days) . ' 天';
        }
        if ($days === 0) {
            return '今天到期';
        }

        return '还剩 ' . $days . ' 天';
    }
}
