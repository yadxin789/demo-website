<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * 环境传感器（P2-01）。
 *
 * 温湿度必采，洁净度粒子数为可选；阈值按区域单独配置。
 */
class EnvironmentSensor extends BaseModel
{
    protected $table = 'environment_sensors';

    protected $fillable = [
        'code', 'name', 'zone', 'work_center_id',
        'temp_min', 'temp_max', 'humidity_min', 'humidity_max',
        'particle_limit', 'is_active', 'remark', 'source',
    ];

    protected $casts = [
        'temp_min' => 'decimal:2',
        'temp_max' => 'decimal:2',
        'humidity_min' => 'decimal:2',
        'humidity_max' => 'decimal:2',
        'particle_limit' => 'integer',
        'is_active' => 'boolean',
    ];

    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class);
    }

    public function readings(): HasMany
    {
        return $this->hasMany(EnvironmentReading::class, 'sensor_id');
    }

    public function latestReading(): HasOne
    {
        return $this->hasOne(EnvironmentReading::class, 'sensor_id')->latestOfMany('reading_at');
    }
}
