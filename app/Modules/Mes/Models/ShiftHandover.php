<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 交接班单（MES P1-06）：挂在接班排班上，一个排班一张交接单。
 */
class ShiftHandover extends BaseModel
{
    protected $fillable = [
        'schedule_id', 'outgoing_schedule_id', 'handover_at', 'from_leader_id', 'to_leader_id',
        'status', 'summary', 'issues', 'safety_note', 'confirmed_at', 'confirmed_by',
    ];

    protected function casts(): array
    {
        return [
            'schedule_id' => 'integer',
            'outgoing_schedule_id' => 'integer',
            'handover_at' => 'datetime',
            'from_leader_id' => 'integer',
            'to_leader_id' => 'integer',
            'confirmed_at' => 'datetime',
            'confirmed_by' => 'integer',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ShiftSchedule::class, 'schedule_id');
    }

    public function outgoing(): BelongsTo
    {
        return $this->belongsTo(ShiftSchedule::class, 'outgoing_schedule_id');
    }

    public function fromLeader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_leader_id');
    }

    public function toLeader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_leader_id');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ShiftHandoverItem::class, 'handover_id')->orderBy('sort')->orderBy('id');
    }

    public function getOpenItemsAttribute(): int
    {
        return $this->items->where('status', 'open')->count();
    }

    public function getCriticalItemsAttribute(): int
    {
        return $this->items->where('status', 'open')->where('severity', 'critical')->count();
    }
}
