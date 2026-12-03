<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 环境读数（P2-01）。
 *
 * status 在写入时按传感器阈值判定：normal / warning / alarm。
 */
class EnvironmentReading extends BaseModel
{
    protected $table = 'environment_readings';

    protected $fillable = [
        'sensor_id', 'reading_at', 'temperature', 'humidity',
        'particle_count', 'status', 'source', 'external_ref', 'note',
    ];

    protected $casts = [
        'reading_at' => 'datetime',
        'temperature' => 'decimal:2',
        'humidity' => 'decimal:2',
        'particle_count' => 'integer',
    ];

    public function sensor(): BelongsTo
    {
        return $this->belongsTo(EnvironmentSensor::class, 'sensor_id');
    }
}
