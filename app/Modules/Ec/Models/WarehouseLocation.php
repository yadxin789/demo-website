<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseLocation extends Model
{
    protected $connection = 'ec';
    protected $table = 'warehouse_locations';

    protected $fillable = ['code', 'warehouse_id', 'aisle', 'shelf', 'layer', 'capacity', 'status'];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }
}
