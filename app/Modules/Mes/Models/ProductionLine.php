<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 产线（MES P1-05）：挂在车间下，工作中心落到产线。
 */
class ProductionLine extends BaseModel
{
    protected $table = 'production_lines';

    protected $fillable = ['workshop_id', 'code', 'name', 'capacity', 'status', 'sort'];

    protected function casts(): array
    {
        return ['workshop_id' => 'integer', 'capacity' => 'integer', 'sort' => 'integer'];
    }

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class);
    }

    public function workCenters(): HasMany
    {
        return $this->hasMany(WorkCenter::class, 'line_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}
