<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Aftersale extends Model
{
    protected $connection = 'ec';
    protected $table = 'after_sales';

    protected $fillable = [
        'code', 'order_id', 'order_item_id', 'type', 'reason', 'evidence', 'status',
        'amount', 'handler_id', 'handled_at', 'return_tracking_no',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(PlatformOrder::class, 'order_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }
}
