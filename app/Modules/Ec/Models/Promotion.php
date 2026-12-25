<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;

class Promotion extends Model
{
    protected $connection = 'ec';
    protected $table = 'promotions';

    protected $fillable = [
        'code', 'name', 'type', 'scope', 'start_at', 'end_at', 'priority',
        'mutex_group', 'status', 'rules', 'remark',
    ];
}
