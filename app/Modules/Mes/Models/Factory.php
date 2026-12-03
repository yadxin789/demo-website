<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 工厂（MES P1-05 多组织）。
 */
class Factory extends BaseModel
{
    protected $fillable = ['code', 'name', 'address', 'manager', 'status', 'sort'];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }

    public function workshops(): HasMany
    {
        return $this->hasMany(Workshop::class)->orderBy('sort')->orderBy('id');
    }

    public function workCenters(): HasMany
    {
        return $this->hasMany(WorkCenter::class);
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}
