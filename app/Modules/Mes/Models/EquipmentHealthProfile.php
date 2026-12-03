<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 设备健康阈值（P2-02 预测性维护）。
 *
 * 一个设备一个指标一条记录；阈值留空表示该侧不设限。
 */
class EquipmentHealthProfile extends BaseModel
{
    protected $table = 'equipment_health_profiles';

    protected $fillable = [
        'equipment_id', 'metric', 'label', 'unit',
        'warning_low', 'warning_high', 'alarm_low', 'alarm_high',
        'baseline_value', 'weight', 'is_active', 'remark',
    ];

    protected $casts = [
        'warning_low' => 'decimal:4',
        'warning_high' => 'decimal:4',
        'alarm_low' => 'decimal:4',
        'alarm_high' => 'decimal:4',
        'baseline_value' => 'decimal:4',
        'weight' => 'integer',
        'is_active' => 'boolean',
    ];

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }
}
