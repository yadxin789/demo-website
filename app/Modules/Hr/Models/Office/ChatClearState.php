<?php

declare(strict_types=1);

namespace App\Modules\Hr\Models\Office;

use Illuminate\Database\Eloquent\Model;

/**
 * 每个成员对每个房间的「清空游标」：只影响本人看到的范围，不删真实消息。
 */
class ChatClearState extends Model
{
    protected $connection = 'hr';
    protected $table = 'chat_clear_states';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['cleared_at' => 'datetime'];
    }
}
