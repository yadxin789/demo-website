<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderAddress extends Model
{
    protected $connection = 'ec';
    protected $table = 'order_addresses';

    protected $fillable = [
        'order_id', 'recipient', 'phone', 'province', 'city', 'district', 'address', 'delivery_method',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(PlatformOrder::class, 'order_id');
    }
}
