<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PickingTask extends Model
{
    protected $connection = 'ec';
    protected $table = 'picking_tasks';

    protected $fillable = ['code', 'order_id', 'warehouse_id', 'status', 'operator_id', 'remark'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(PlatformOrder::class, 'order_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PickingItem::class, 'picking_task_id');
    }
}
