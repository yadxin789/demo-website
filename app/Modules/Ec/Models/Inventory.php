<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inventory extends Model
{
    protected $connection = 'ec';
    protected $table = 'inventories';

    protected $fillable = [
        'sku_id', 'warehouse_id', 'available_qty', 'reserved_qty', 'in_transit_qty',
        'safety_min', 'safety_max', 'last_changed_at',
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
