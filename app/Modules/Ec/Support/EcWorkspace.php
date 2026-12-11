<?php

declare(strict_types=1);

namespace App\Modules\Ec\Support;

use App\Modules\Ec\Database\Seeders\RoleSeeder;
use App\Modules\Ec\Models\User;

/**
 * 岗位工作区定义：岗位 → 角色 → 首屏落点 / 权限口径。
 *
 * EC 的账号只挂在岗位上，角色由岗位派生；本类集中提供「这个账号该进哪个
 * 界面」的判断，避免登录、门户跳转与权限中间件各写一套落点逻辑。
 */
class EcWorkspace
{
    /** 登录后统一进入「仪表盘」的岗位（业务岗位 + 系统管理员 + 审计员） */
    public const DASHBOARD_ROLES = [
        'system_admin', 'operation_manager', 'shop_operator', 'product_specialist',
        'integration_specialist', 'customer_service', 'warehouse_manager',
        'fulfillment_clerk', 'finance_staff', 'data_analyst', 'auditor',
    ];

    public static function role(?User $user): string
    {
        return $user?->roleCode() ?? '';
    }

    public static function label(string $role): string
    {
        return RoleSeeder::ROLES[$role] ?? ($role !== '' ? $role : '未分配岗位');
    }

    public static function can(?User $user, string $permission): bool
    {
        return (bool) $user?->hasEcPermission($permission);
    }

    /** 岗位首屏：统一仪表盘；异常账号再退到可控页面 */
    public static function homeRoute(?User $user): string
    {
        if (! $user) {
            return 'ec.login';
        }

        if (self::can($user, 'dashboard.view')) {
            return 'ec.dashboard';
        }

        if (self::can($user, 'system.audit.view')) {
            return 'ec.console.ops';
        }

        if (self::can($user, 'system.user.manage')) {
            return 'ec.console.home';
        }

        return 'ec.profile';
    }
}
