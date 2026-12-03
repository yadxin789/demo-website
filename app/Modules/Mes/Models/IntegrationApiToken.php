<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 对外集成 API Token。
 *
 * 明文只在创建时返回一次，数据库仅保存 SHA-256 摘要；abilities 控制接口权限域。
 */
class IntegrationApiToken extends BaseModel
{
    protected $table = 'integration_api_tokens';

    protected $casts = [
        'abilities' => 'array',
        'active' => 'bool',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function hasAbility(string $ability): bool
    {
        $abilities = $this->abilities ?? [];

        return in_array('*', $abilities, true) || in_array($ability, $abilities, true);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
