<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 能耗读数（P2-01）。
 *
 * reading_value 是表计累计读数，consumption 是相对上一条的区间消费。
 */
class EnergyReading extends BaseModel
{
    protected $table = 'energy_readings';

    protected $fillable = [
        'meter_id', 'reading_at', 'reading_value', 'consumption',
        'source', 'external_ref', 'note',
    ];

    protected $casts = [
        'reading_at' => 'datetime',
        'reading_value' => 'decimal:4',
        'consumption' => 'decimal:4',
    ];

    public function meter(): BelongsTo
    {
        return $this->belongsTo(EnergyMeter::class, 'meter_id');
    }
}
