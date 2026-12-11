<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;

class EcChatMessage extends Model
{
    protected $connection = 'ec';
    protected $table = 'lobby_chat_messages';

    public $timestamps = false;

    protected $fillable = ['room_id', 'user_id', 'user_name', 'body', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];
}
