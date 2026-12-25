<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseArrival extends Model
{
    protected $connection = 'ec';
    protected $table = 'purchase_arrivals';

    protected $fillable = [
        'code', 'purchase_order_id', 'warehouse_id', 'status', 'arrived_at', 'operator_id', 'remark',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }
}
