<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * 排班（MES P1-06）：产线 + 日期 + 班次的唯一排班记录。
 */
class ShiftSchedule extends BaseModel
{
    protected $fillable = [
        'schedule_date', 'production_line_id', 'shift_id', 'team_name', 'leader_id',
        'planned_headcount', 'status', 'note', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'schedule_date' => 'date',
            'production_line_id' => 'integer',
            'shift_id' => 'integer',
            'leader_id' => 'integer',
            'planned_headcount' => 'integer',
            'created_by' => 'integer',
        ];
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(ProductionLine::class, 'production_line_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function leader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'leader_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function handover(): HasOne
    {
        return $this->hasOne(ShiftHandover::class, 'schedule_id');
    }

    /** 排班日期 + 班次，用于列表与交接单标题。 */
    public function getLabelAttribute(): string
    {
        return $this->schedule_date?->format('m-d').' '.($this->shift?->name ?? '');
    }
}
