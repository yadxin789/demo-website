<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Settlement extends Model
{
    protected $connection = 'ec';
    protected $table = 'settlements';

    protected $fillable = [
        'settlement_no', 'platform_id', 'shop_id', 'period', 'payable_amount', 'status',
        'settled_at', 'currency', 'local_amount',
    ];

    public function platform(): BelongsTo
    {
        return $this->belongsTo(Platform::class, 'platform_id');
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'shop_id');
    }
}
