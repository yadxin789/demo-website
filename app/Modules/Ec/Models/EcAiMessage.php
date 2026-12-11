<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EcAiMessage extends Model
{
    protected $connection = 'ec';
    protected $table = 'ai_messages';

    protected $fillable = ['conversation_id', 'role', 'content', 'meta'];

    protected $casts = ['meta' => 'array'];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(EcAiConversation::class, 'conversation_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(EcAiAttachment::class, 'message_id')->orderBy('id');
    }
}
