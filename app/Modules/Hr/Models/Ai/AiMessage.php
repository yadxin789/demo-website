<?php

declare(strict_types=1);

namespace App\Modules\Hr\Models\Ai;

use Illuminate\Database\Eloquent\Model;

class AiMessage extends Model
{
    protected $connection = 'hr';
    protected $table = 'ai_messages';
    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
