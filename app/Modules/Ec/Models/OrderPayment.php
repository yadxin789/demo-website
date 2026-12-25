<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderPayment extends Model
{
    protected $connection = 'ec';
    protected $table = 'order_payments';

    protected $fillable = ['order_id', 'channel', 'transaction_no', 'amount', 'status', 'paid_at', 'serial_no'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(PlatformOrder::class, 'order_id');
    }
}
