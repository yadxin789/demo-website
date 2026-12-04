<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\AuditLog;
use App\Modules\Mes\Models\Delegation;
use App\Modules\Mes\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * 审批代理服务（Sprint 1.5）。
 *
 * 规则：
 *  - 只能代理自己拥有的角色；
 *  - 必须有起止时间，最长 30 天；
 *  - 不能代理给自己；
 *  - 到期自动置 expired，撤销留审计。
 */
class DelegationService
{
    public const MAX_DAYS = 30;

    /** @return Collection<int, Delegation> */
    public function activeFor(?User $user): Collection
    {
        if ($user === null) {
            return collect();
        }

        $this->expire();

        return Delegation::query()
            ->with(['delegator:id,name,username', 'delegatee:id,name,username'])
            ->where('delegatee_id', $user->id)
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderBy('ends_at')
            ->get();
    }

    public function hasActive(User $delegatee, string $role): bool
    {
        return $this->activeFor($delegatee)->contains(fn (Delegation $d) => $d->role_name === $role);
    }

    public function grant(
        User $delegator,
        User $delegatee,
        string $role,
        CarbonInterface $startsAt,
        CarbonInterface $endsAt,
        ?string $reason = null,
    ): Delegation {
        abort_if($delegator->is($delegatee), 422, '不能代理给自己。');
        abort_unless($delegator->hasRole($role), 422, '只能代理自己拥有的角色。');
        abort_if($endsAt->lte($startsAt), 422, '结束时间必须晚于开始时间。');
        abort_if($startsAt->diffInDays($endsAt) > self::MAX_DAYS, 422, '代理期限不能超过 30 天。');

        $delegation = Delegation::query()->create([
            'delegator_id' => $delegator->id,
            'delegatee_id' => $delegatee->id,
            'role_name' => $role,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'reason' => $reason,
            'status' => 'active',
        ]);

        AuditLog::record('delegation.grant', "代理授权：{$delegator->name} → {$delegatee->name} / {$role}", [
            'delegation_id' => $delegation->id,
            'role' => $role,
            'starts_at' => $startsAt->toDateTimeString(),
            'ends_at' => $endsAt->toDateTimeString(),
        ]);

        return $delegation;
    }

    public function revoke(Delegation $delegation, ?string $reason = null): void
    {
        $delegation->update(['status' => 'revoked']);

        AuditLog::record('delegation.revoke', "撤销代理：{$delegation->delegator?->name} → {$delegation->delegatee?->name} / {$delegation->role_name}", [
            'delegation_id' => $delegation->id,
            'reason' => $reason,
        ]);
    }

    public function expire(): int
    {
        return Delegation::query()
            ->where('status', 'active')
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now())
            ->update(['status' => 'expired']);
    }
}
