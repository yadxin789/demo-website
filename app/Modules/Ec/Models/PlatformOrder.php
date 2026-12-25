<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlatformOrder extends Model
{
    protected $connection = 'ec';
    protected $table = 'platform_orders';

    protected $fillable = [
        'tenant_id', 'order_no', 'platform_order_no', 'shop_id', 'buyer_nick',
        'total_amount', 'discount', 'shipping_fee', 'paid_amount', 'order_status',
        'payment_status', 'ordered_at', 'paid_at', 'shipped_at', 'completed_at',
        'exception_flag', 'remark', 'raw_data', 'currency', 'exchange_rate', 'local_amount',
    ];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'shop_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    public function address(): HasMany
    {
        return $this->hasMany(OrderAddress::class, 'order_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class, 'order_id');
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(OrderStatusLog::class, 'order_id');
    }

    public function aftersales(): HasMany
    {
        return $this->hasMany(Aftersale::class, 'order_id');
    }
}
