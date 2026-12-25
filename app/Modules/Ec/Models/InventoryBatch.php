<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryBatch extends Model
{
    protected $connection = 'ec';
    protected $table = 'inventory_batches';

    protected $fillable = [
        'sku_id', 'warehouse_id', 'location_id', 'batch_no', 'produced_at',
        'expire_at', 'qty', 'locked', 'remark',
    ];

    public function sku(): BelongsTo
    {
        return $this->belongsTo(ProductSku::class, 'sku_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }
}
