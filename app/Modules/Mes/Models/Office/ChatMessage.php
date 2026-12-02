<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models\Office;

use App\Modules\Mes\Models\BaseModel;

class ChatMessage extends BaseModel
{
    protected $table = 'chat_messages';
    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
