<?php

declare(strict_types=1);

namespace App\Modules\Hr\Models\System;

use Illuminate\Database\Eloquent\Model;

class WecomConfig extends Model
{
    protected $connection = 'hr';
    protected $table = 'wecom_configs';
    protected $guarded = ['id'];
    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return [
            'status' => 'boolean',
            'secret' => 'encrypted',
        ];
    }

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
