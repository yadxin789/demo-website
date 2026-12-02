<?php

declare(strict_types=1);

namespace App\Modules\Shop\Models;

class WecomConfig extends BaseModel
{
    protected $table = 'wecom_configs';
    protected $fillable = ['corp_id', 'agent_id', 'secret', 'callback_token', 'aes_key', 'status'];
    protected $hidden = ['secret'];
    protected $casts = ['status' => 'boolean', 'secret' => 'encrypted'];

    public static function current(): ?self
    {
        return static::query()->orderByDesc('id')->first();
    }

    public function ready(): bool
    {
        return $this->status
            && (string) $this->corp_id !== ''
            && (string) $this->agent_id !== ''
            && (string) $this->secret !== '';
    }
}
