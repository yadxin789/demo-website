<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 审批代理（Sprint 1.5）。
 *
 * 代理只授予某个角色的一段有期限使用权，不改变被代理人本身的组织范围。
 */
class Delegation extends BaseModel
{
    protected $fillable = [
        'delegator_id', 'delegatee_id', 'role_name',
        'starts_at', 'ends_at', 'reason', 'status',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function delegator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegator_id');
    }

    public function delegatee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegatee_id');
    }

    public function isActive(): bool
    {
        return $this->status === 'active'
            && ($this->starts_at === null || $this->starts_at->isPast())
            && ($this->ends_at === null || $this->ends_at->isFuture());
    }
}
