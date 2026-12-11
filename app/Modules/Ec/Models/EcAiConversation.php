<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class EcAiConversation extends Model
{
    use SoftDeletes;

    protected $connection = 'ec';
    protected $table = 'ai_conversations';

    protected $fillable = [
        'user_id', 'title', 'skill_slug', 'model_id', 'message_count', 'last_message_at',
    ];

    protected $casts = [
        'last_message_at' => 'datetime',
        'message_count' => 'integer',
        'model_id' => 'integer',
    ];

    public function messages(): HasMany
    {
        return $this->hasMany(EcAiMessage::class, 'conversation_id')->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(EcAiAttachment::class, 'conversation_id')->orderBy('id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
