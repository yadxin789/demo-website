<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;

class EcChatClearState extends Model
{
    protected $connection = 'ec';
    protected $table = 'lobby_chat_clear_states';

    protected $fillable = ['room_id', 'user_id', 'last_cleared_message_id'];
}
