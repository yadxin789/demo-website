<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderDiscount extends Model
{
    protected $connection = 'ec';
    protected $table = 'order_discounts';

    protected $fillable = [
        'order_id', 'source_type', 'source_id', 'source_name', 'discount_amount', 'detail',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(PlatformOrder::class, 'order_id');
    }
}
