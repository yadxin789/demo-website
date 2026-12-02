<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models\System;

use App\Modules\Mes\Models\BaseModel;

class WecomBinding extends BaseModel
{
    protected $table = 'wecom_bindings';

    protected function casts(): array
    {
        return ['bound_at' => 'datetime'];
    }
}
