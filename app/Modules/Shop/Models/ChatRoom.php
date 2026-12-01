<?php

namespace App\Modules\Shop\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChatRoom extends BaseModel
{
    public const TYPE_GROUP = 'group';

    public const TYPE_DIRECT = 'direct';

    protected $fillable = ['type', 'name', 'created_by', 'last_message_at'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'chat_room_user', 'room_id', 'user_id')
            ->withPivot('read_at');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'room_id')->orderByDesc('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
