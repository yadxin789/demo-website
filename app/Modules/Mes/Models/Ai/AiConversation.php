<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models\Ai;

use App\Modules\Mes\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiConversation extends BaseModel
{
    protected $table = 'ai_conversations';

    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class, 'conversation_id')->orderBy('id');
    }
}
