<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;

class ExpressCompany extends Model
{
    protected $connection = 'ec';
    protected $table = 'express_companies';

    protected $fillable = ['code', 'name', 'tracking_url', 'status'];
}
