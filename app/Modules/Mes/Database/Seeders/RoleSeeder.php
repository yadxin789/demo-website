<?php

declare(strict_types=1);

namespace App\Modules\Mes\Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * MES 五个角色（规划书 §5.1）。
 *
 * 分工边界：
 * - admin 系统管理员：只做后台管理（账号/岗位/角色/部门、基础数据设置、运维监控、
 *   数据库维护、共享通知），不授予任何前台业务权限。
 * - planner 生产计划员：工单创建/下达、排产、主数据查看、产量报表、报工记录。
 * - leader 班组长：派工报工、领料发料、完工入库、追溯、SOP、现场相关报表。
 * - inspector 质检员：检验单/模板/不良处置、工单只读、良率分析。
 * - equipment 设备工程师：设备台账、点检报修、保养计划、OEE 报表。
 *
 * 除 shared.notification 等通用共享权限外，各岗位权限互不重叠。
 */
class RoleSeeder extends Seeder
{
    /** 角色名 => 中文名（用于界面显示） */
    public const ROLES = [
        'planner' => '生产计划员',
        'leader' => '班组长',
        'inspector' => '质检员',
        'equipment' => '设备工程师',
        'admin' => '系统管理员',
    ];

    /** 角色 => 权限 */
    private const GRANTS = [
        'planner' => [
            'master.view',
            'master.manage',
            'work-order.view',
            'work-order.create',
            'work-order.release',
            'schedule.view',
            'report.view',
            'report.output',
            'trace.view',
            'sop.view',
            'kanban.view',
            'andon.view',
            'tooling.view',
            'skill.view',
            'wip.view',
            'wip.manage',
            'org.view',
            'org.manage',
            'shift.view',
            'shift.manage',
            'import.run',
            'energy.view',
            'cost.view',
            'cost.manage',
            'document.view',
            'document.manage',
            'recall.view',
            'recall.manage',
            'ai.view',
            'ai.schedule',
            'ai.anomaly',
            'ai.knowledge',
            'ai.vision',
            'shared.notification',
        ],
        'leader' => [
            'master.view',
            'master.manage',
            'work-order.view',
            'work-order.dispatch',
            'report.create',
            'issue.manage',
            'receipt.view',
            'quality.view',
            'trace.view',
            'sop.view',
            'kanban.view',
            'andon.view',
            'andon.manage',
            'tooling.view',
            'tooling.manage',
            'skill.view',
            'skill.manage',
            'wip.view',
            'wip.manage',
            'report.view',
            'report.output',
            'report.yield',
            'report.labor',
            'org.view',
            'shift.view',
            'shift.manage',
            'shift.confirm',
            'energy.view',
            'cost.view',
            'document.view',
            'document.approve',
            'recall.view',
            'ai.view',
            'ai.anomaly',
            'ai.knowledge',
            'ai.vision',
            'shared.notification',
        ],
        'inspector' => [
            'work-order.view',
            'quality.view',
            'quality.manage',
            'andon.view',
            'andon.manage',
            'tooling.view',
            'tooling.manage',
            'skill.view',
            'wip.view',
            'trace.view',
            'sop.view',
            'document.view',
            'document.approve',
            'recall.view',
            'ai.view',
            'ai.anomaly',
            'ai.knowledge',
            'ai.vision',
            'report.yield',
            'org.view',
            'shift.view',
            'shared.notification',
        ],
        'equipment' => [
            'equipment.view',
            'equipment.manage',
            'andon.view',
            'andon.manage',
            'tooling.view',
            'tooling.manage',
            'skill.view',
            'report.oee',
            'org.view',
            'shift.view',
            'energy.view',
            'energy.manage',
            'ai.view',
            'ai.anomaly',
            'ai.knowledge',
            'shared.notification',
        ],
        'admin' => [
            'system.manage',
            'andon.view',
            'andon.manage',
            'tooling.view',
            'tooling.manage',
            'skill.view',
            'skill.manage',
            'wip.view',
            'wip.manage',
            'org.view',
            'org.manage',
            'shift.view',
            'shift.manage',
            'shift.confirm',
            'energy.view',
            'energy.manage',
            'cost.view',
            'cost.manage',
            'document.view',
            'document.manage',
            'document.approve',
            'recall.view',
            'recall.manage',
            'ai.view',
            'ai.schedule',
            'ai.anomaly',
            'ai.knowledge',
            'ai.vision',
            'shared.notification',
        ],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::ROLES as $name => $label) {
            Role::findOrCreate($name, 'mes');
        }

        foreach (self::GRANTS as $role => $permissions) {
            Role::findByName($role, 'mes')->syncPermissions($permissions);
        }
    }
}
