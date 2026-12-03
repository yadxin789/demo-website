<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 车间（MES P1-05）：挂在工厂下，再下挂产线。
 */
class Workshop extends BaseModel
{
    protected $fillable = ['factory_id', 'code', 'name', 'manager', 'status', 'sort'];

    protected function casts(): array
    {
        return ['factory_id' => 'integer', 'sort' => 'integer'];
    }

    public function factory(): BelongsTo
    {
        return $this->belongsTo(Factory::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ProductionLine::class, 'workshop_id')->orderBy('sort')->orderBy('id');
    }

    public function workCenters(): HasMany
    {
        return $this->hasMany(WorkCenter::class, 'workshop_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}
