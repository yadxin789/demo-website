<?php

namespace App\Modules\Erp\Models\Sales;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 出货单明细（财务闭环用）：本次出库数量与出库时点结转成本。
 */
class ShipmentLine extends \App\Modules\Erp\Models\BaseModel
{
    protected $fillable = [
        'shipment_id', 'order_line_id', 'material_id', 'qty', 'unit_cost', 'cost_amount',
    ];

    protected $casts = [
        'qty' => 'decimal:2',
        'unit_cost' => 'decimal:4',
        'cost_amount' => 'decimal:2',
    ];

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }

    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(SalesOrderLine::class, 'order_line_id');
    }
}