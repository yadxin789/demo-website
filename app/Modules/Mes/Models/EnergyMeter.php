<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * 能耗表计（P2-01）。
 *
 * 每块表计挂一个工作中心；水/电/气/压缩空气通过 type 区分，unit 决定展示单位。
 */
class EnergyMeter extends BaseModel
{
    protected $table = 'energy_meters';

    protected $fillable = [
        'code', 'name', 'type', 'unit', 'work_center_id',
        'rate', 'monthly_quota', 'is_active', 'remark', 'source',
    ];

    protected $casts = [
        'rate' => 'decimal:4',
        'monthly_quota' => 'decimal:3',
        'is_active' => 'boolean',
    ];

    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class);
    }

    public function readings(): HasMany
    {
        return $this->hasMany(EnergyReading::class, 'meter_id');
    }

    public function latestReading(): HasOne
    {
        return $this->hasOne(EnergyReading::class, 'meter_id')->latestOfMany('reading_at');
    }
}
