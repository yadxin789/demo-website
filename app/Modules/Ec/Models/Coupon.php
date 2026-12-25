<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $connection = 'ec';
    protected $table = 'coupons';

    protected $fillable = [
        'code', 'name', 'type', 'value', 'threshold', 'start_at', 'end_at',
        'total_qty', 'used_qty', 'status', 'remark',
    ];
}
