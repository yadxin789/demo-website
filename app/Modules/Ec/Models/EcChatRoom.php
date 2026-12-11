<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EcChatRoom extends Model
{
    protected $connection = 'ec';
    protected $table = 'lobby_chat_rooms';

    protected $fillable = ['name', 'room_type'];

    public function messages(): HasMany
    {
        return $this->hasMany(EcChatMessage::class, 'room_id')->orderBy('id');
    }
}
