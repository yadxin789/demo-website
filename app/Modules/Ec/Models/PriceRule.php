<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;

class PriceRule extends Model
{
    protected $connection = 'ec';
    protected $table = 'price_rules';

    protected $fillable = ['code', 'name', 'target', 'condition', 'action', 'priority', 'status'];
}
