<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;

class ExchangeRate extends Model
{
    protected $connection = 'ec';
    protected $table = 'exchange_rates';

    protected $fillable = ['base_code', 'target_code', 'rate', 'rate_date', 'source', 'status'];
}
