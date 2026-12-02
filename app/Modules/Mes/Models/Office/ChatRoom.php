<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models\Office;

use App\Modules\Mes\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChatRoom extends BaseModel
{
    protected $table = 'chat_rooms';

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'room_id')->orderBy('id');
    }
}
