<?php

declare(strict_types=1);

namespace App\Modules\Hr\Models\Office;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 聊天室房间（HR 自有，不与其它产品共享）。
 */
class ChatRoom extends Model
{
    protected $connection = 'hr';
    protected $table = 'chat_rooms';
    protected $guarded = ['id'];

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'room_id')->orderBy('id');
    }
}
