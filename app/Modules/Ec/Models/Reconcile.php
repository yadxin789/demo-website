<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reconcile extends Model
{
    protected $connection = 'ec';
    protected $table = 'reconciles';

    protected $fillable = [
        'shop_id', 'period', 'order_amount', 'refund_amount', 'commission', 'receivable',
        'difference', 'status',
    ];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'shop_id');
    }
}
