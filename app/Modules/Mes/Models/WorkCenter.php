<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * WorkCenter 模型（MES）。
 *
 * extends BaseModel：$connection = 'mes'，表名列名都不带产品前缀（MC-01）。
 * 本类不引用 ERP / PM / Shop 的任何类或表（MC-03）。
 */
class WorkCenter extends BaseModel
{
    protected $fillable = ['code', 'name', 'workshop', 'factory_id', 'workshop_id', 'line_id', 'daily_capacity', 'status'];

    protected $casts = ['daily_capacity' => 'integer', 'factory_id' => 'integer', 'workshop_id' => 'integer', 'line_id' => 'integer'];

    public function factory(): BelongsTo
    {
        return $this->belongsTo(Factory::class);
    }

    public function workshopUnit(): BelongsTo
    {
        return $this->belongsTo(Workshop::class, 'workshop_id');
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(ProductionLine::class, 'line_id');
    }

    public function operations(): HasMany
    {
        return $this->hasMany(WorkOrderOperation::class);
    }

    public function equipments(): HasMany
    {
        return $this->hasMany(Equipment::class);
    }
}