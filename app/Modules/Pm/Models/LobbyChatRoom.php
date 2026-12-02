<?php

declare(strict_types=1);

namespace App\Modules\Pm\Models;

class LobbyChatRoom extends BaseModel
{
    protected $table = 'lobby_chat_rooms';

    public function messages()
    {
        return $this->hasMany(LobbyChatMessage::class, 'room_id')->orderBy('id');
    }
}
