<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialTransaction extends Model
{
    protected $connection = 'ec';
    protected $table = 'financial_transactions';

    protected $fillable = [
        'type', 'shop_id', 'order_no', 'settlement_no', 'amount', 'channel', 'occurred_at', 'remark',
    ];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'shop_id');
    }
}
