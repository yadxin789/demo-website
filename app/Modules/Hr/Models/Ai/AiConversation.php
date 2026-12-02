<?php

declare(strict_types=1);

namespace App\Modules\Hr\Models\Ai;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiConversation extends Model
{
    protected $connection = 'hr';
    protected $table = 'ai_conversations';
    protected $guarded = ['id'];

    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class, 'conversation_id')->orderBy('id');
    }
}
