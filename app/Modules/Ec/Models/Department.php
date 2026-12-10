<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;

class Department extends Model
{
    protected $connection = 'ec';
    protected $table = 'departments';

    protected $fillable = ['code', 'name', 'sort', 'status'];
}
