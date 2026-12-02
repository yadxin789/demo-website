<?php

declare(strict_types=1);

namespace App\Modules\Shop\Models;

class WecomBinding extends BaseModel
{
    protected $table = 'wecom_bindings';
    protected $fillable = ['user_id', 'wecom_userid', 'bound_at'];
    protected $casts = ['bound_at' => 'datetime'];
}
