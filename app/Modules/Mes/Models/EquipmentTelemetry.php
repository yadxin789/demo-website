<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * IoT / PLC 设备遥测。
 *
 * 只做采集与展示，不自动改设备运行状态，避免网关误报把生产设备置为停机。
 */
class EquipmentTelemetry extends BaseModel
{
    protected $table = 'equipment_telemetry';

    protected $casts = [
        'value' => 'decimal:4',
        'payload' => 'array',
        'recorded_at' => 'datetime',
    ];

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }
}
