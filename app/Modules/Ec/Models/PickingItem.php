<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PickingItem extends Model
{
    protected $connection = 'ec';
    protected $table = 'picking_items';

    public $timestamps = false;

    protected $fillable = ['picking_task_id', 'order_item_id', 'sku_id', 'qty', 'collected_qty'];

    public function task(): BelongsTo
    {
        return $this->belongsTo(PickingTask::class, 'picking_task_id');
    }

    public function sku(): BelongsTo
    {
        return $this->belongsTo(ProductSku::class, 'sku_id');
    }
}
