<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $connection = 'ec';
    protected $table = 'order_items';

    protected $fillable = [
        'order_id', 'sku_id', 'platform_sku', 'title', 'specs', 'quantity', 'price',
        'subtotal', 'aftersale_flag', 'currency', 'local_amount',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(PlatformOrder::class, 'order_id');
    }

    public function sku(): BelongsTo
    {
        return $this->belongsTo(ProductSku::class, 'sku_id');
    }
}
