<?php

declare(strict_types=1);

namespace App\Modules\Mes\Database\Seeders;

use App\Modules\Mes\Models\Delegation;
use App\Modules\Mes\Models\User;
use App\Modules\Mes\Services\DelegationService;
use Illuminate\Database\Seeder;

/**
 * 代理演示数据（Sprint 1.5）：2 条有期限的代理。
 *
 * 计划员出差 → 物控代排产；仓管请假 → 班组长代收料。
 * 幂等：同一对账号 + 角色只保留一条。
 */
class DelegationSeeder extends Seeder
{
    public function run(): void
    {
        $service = app(DelegationService::class);

        $examples = [
            ['zhoumin@demo.com', 'sunqian@demo.com', 'planner', 7, '计划员出差，物控代排产'],
            ['wugang@demo.com', 'chengang@demo.com', 'warehouse', 3, '仓管请假，班组长代收料'],
        ];

        foreach ($examples as [$fromEmail, $toEmail, $role, $days, $reason]) {
            $delegator = User::query()->where('email', $fromEmail)->first();
            $delegatee = User::query()->where('email', $toEmail)->first();

            if (! $delegator || ! $delegatee) {
                continue;
            }

            $exists = Delegation::query()
                ->where('delegator_id', $delegator->id)
                ->where('delegatee_id', $delegatee->id)
                ->where('role_name', $role)
                ->where('status', 'active')
                ->exists();

            if ($exists) {
                continue;
            }

            $service->grant(
                $delegator,
                $delegatee,
                $role,
                now()->startOfDay()->addHours(8),
                now()->addDays($days)->setTime(18, 0),
                $reason,
            );
        }
    }
}
