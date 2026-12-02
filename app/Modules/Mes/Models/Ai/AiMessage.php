<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models\Ai;

use App\Modules\Mes\Models\BaseModel;

class AiMessage extends BaseModel
{
    protected $table = 'ai_messages';
    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
