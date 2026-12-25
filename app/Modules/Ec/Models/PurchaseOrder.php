<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    protected $connection = 'ec';
    protected $table = 'purchase_orders';

    protected $fillable = [
        'code', 'supplier_id', 'request_id', 'warehouse_id', 'status', 'total_amount',
        'expected_at', 'operator_id', 'remark',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class, 'purchase_order_id');
    }
}
