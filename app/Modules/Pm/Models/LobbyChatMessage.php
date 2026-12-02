<?php

declare(strict_types=1);

namespace App\Modules\Pm\Models;

class LobbyChatMessage extends BaseModel
{
    protected $table = 'lobby_chat_messages';
    public $timestamps = false;
    protected $casts = ['created_at' => 'datetime'];
}
