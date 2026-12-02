<?php

declare(strict_types=1);

namespace App\Modules\Hr\Models\System;

use Illuminate\Database\Eloquent\Model;

class WecomBinding extends Model
{
    protected $connection = 'hr';
    protected $table = 'wecom_bindings';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['bound_at' => 'datetime'];
    }
}
