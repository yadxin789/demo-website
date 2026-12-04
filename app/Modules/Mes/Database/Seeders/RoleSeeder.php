<?php

declare(strict_types=1);

namespace App\Modules\Mes\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * MES 角色与授权（Sprint 1 / P0）。
 *
 * 15 个角色对应 18 个演示账号；旧 5 角色保留一个 Sprint 用于回滚，不再新增授权。
 *
 * 边界：
 * - admin 只做系统管理，不持有任何前台业务权限；
 * - planner 不发布工单、不改 BOM/工艺、不定成本、不改组织；
 * - leader 不发技能证、不批文档、不改校准、不改 BOM；
 * - inspector 只做本工位检验，不批让步、不放行 OQC；
 * - PE 发起 ECN，但不能批准自己的 ECN；
 * - QE 发起召回/CAPA，但不能批准自己的召回/CAPA；
 * - QM 负责 MRB/召回/让步/质量文档批准；
 * - MT 执行维修，ME 验收；CAL 执行校准，QE/QM 批准。
 */
class RoleSeeder extends Seeder
{
    /** 角色名 => 中文名（界面显示） */
    public const ROLES = [
        'production_manager' => '生产经理',
        'planner' => '生产计划员',
        'material_planner' => '物控/齐套员',
        'leader' => '班组长',
        'operator' => '操作员',
        'warehouse' => '仓管',
        'process_engineer' => 'PE 工艺工程师',
        'equipment_engineer' => 'ME 设备工程师',
        'maintenance_tech' => '维修技术员',
        'quality_manager' => '质量经理',
        'quality_engineer' => 'QE 质量工程师',
        'inspector' => '检验员',
        'document_controller' => 'DCC 文控',
        'calibration_tech' => '计量/校准员',
        'admin' => '系统管理员',
    ];

    /** 旧角色：仅 equipment 不再使用，保留用于回滚 */
    public const LEGACY_ROLES = ['equipment'];

    /** 角色 => 权限 */
    private const GRANTS = [
        'production_manager' => [
            'master.view',
            'work-order.view', 'work-order.update', 'work-order.change', 'work-order.release', 'work-order.close',
            'schedule.view',
            'report.view', 'report.output', 'report.yield', 'report.labor', 'report.oee',
            'trace.view', 'sop.view', 'kanban.view',
            'quality.view', 'quality.inspection.view', 'quality.engineering.view',
            'equipment.view', 'cost.view', 'org.view',
            'document.view', 'document.approve',
            'recall.view',
            'ecn.view', 'ecn.approve',
            'ai.view', 'ai.anomaly', 'ai.knowledge',
            'shared.notification',
        ],

        'planner' => [
            'master.view',
            'work-order.view', 'work-order.create', 'work-order.update', 'work-order.change', 'work-order.close',
            'schedule.view',
            'report.view', 'report.output',
            'trace.view', 'sop.view', 'kanban.view',
            'tooling.view', 'skill.view', 'wip.view',
            'org.view', 'shift.view', 'shift.manage',
            'import.run', 'energy.view', 'cost.view',
            'document.view', 'recall.view',
            'quality.view', 'quality.inspection.view',
            'ecn.view',
            'ai.view', 'ai.schedule', 'ai.anomaly', 'ai.knowledge', 'ai.vision',
            'shared.notification',
        ],

        'material_planner' => [
            'master.view',
            'work-order.view', 'schedule.view',
            'report.view',
            'issue.manage', 'receipt.view',
            'trace.view', 'sop.view', 'kanban.view',
            'wip.view', 'org.view', 'shift.view',
            'cost.view',
            'quality.view', 'quality.inspection.view',
            'ai.view', 'ai.anomaly', 'ai.knowledge',
            'shared.notification',
        ],

        'leader' => [
            'master.view',
            'work-order.view', 'work-order.dispatch',
            'report.create', 'report.view', 'issue.manage', 'receipt.view',
            'quality.view', 'quality.inspection.view',
            'trace.view', 'sop.view', 'kanban.view',
            'andon.view', 'andon.call', 'andon.respond', 'andon.close',
            'tooling.view', 'skill.view', 'skill.verify',
            'wip.view', 'wip.manage',
            'report.output', 'report.yield', 'report.labor',
            'org.view', 'shift.view', 'shift.manage', 'shift.confirm',
            'energy.view', 'cost.view', 'document.view', 'recall.view',
            'ecn.view',
            'ai.view', 'ai.anomaly', 'ai.knowledge', 'ai.vision',
            'shared.notification',
        ],

        'operator' => [
            'report.create', 'report.view',
            'sop.view', 'kanban.view',
            'andon.view', 'andon.call',
            'tooling.view', 'skill.view', 'equipment.view',
            'quality.inspection.view',
            'scan.execute',
            'ai.view', 'ai.knowledge',
            'shared.notification',
        ],

        'warehouse' => [
            'master.view', 'work-order.view',
            'issue.manage', 'receipt.view', 'receipt.create',
            'trace.view', 'sop.view',
            'quality.view', 'quality.inspection.view',
            'wip.view', 'org.view',
            'scan.execute',
            'ai.view', 'ai.knowledge',
            'shared.notification',
        ],

        'process_engineer' => [
            'master.view',
            'engineering.material.manage', 'engineering.bom.manage', 'engineering.routing.manage',
            'engineering.workcenter.manage', 'engineering.shift.manage',
            'ecn.view', 'ecn.create', 'ecn.submit', 'ecn.review', 'ecn.apply',
            'work-order.view', 'schedule.view', 'report.view',
            'quality.view', 'quality.engineering.view', 'quality.template.manage',
            'trace.view', 'sop.view',
            'document.view', 'document.create', 'document.submit', 'document.review',
            'tooling.view', 'tooling.design', 'tooling.manage', 'skill.view',
            'org.view', 'cost.view',
            'ai.view', 'ai.anomaly', 'ai.knowledge', 'ai.vision',
            'shared.notification',
        ],

        'equipment_engineer' => [
            'equipment.view', 'equipment.manage', 'maintenance.approve',
            'work-order.view', 'report.view', 'report.oee',
            'trace.view', 'sop.view', 'tooling.view', 'tooling.manage', 'skill.view',
            'org.view', 'shift.view',
            'energy.view', 'energy.manage', 'cost.view',
            'document.view',
            'andon.view', 'andon.respond', 'andon.close',
            'ai.view', 'ai.anomaly', 'ai.knowledge',
            'shared.notification',
        ],

        'maintenance_tech' => [
            'equipment.view', 'maintenance.execute',
            'andon.view', 'andon.respond', 'andon.close',
            'tooling.view', 'skill.view', 'sop.view', 'document.view',
            'org.view', 'shift.view', 'energy.view',
            'ai.view', 'ai.knowledge',
            'shared.notification',
        ],

        'quality_manager' => [
            'quality.view',
            'quality.inspection.view', 'quality.engineering.view',
            'quality.mrb.approve', 'quality.recall.approve',
            'quality.concession.approve', 'quality.capa.approve',
            'quality.template.manage',
            'work-order.view', 'report.view', 'report.yield', 'cost.view',
            'document.view', 'document.approve',
            'org.view', 'recall.view', 'ecn.view', 'ecn.review',
            'skill.manage',
            'ai.view', 'ai.anomaly', 'ai.knowledge', 'ai.vision',
            'shared.notification',
        ],

        'quality_engineer' => [
            'quality.view',
            'quality.inspection.view', 'quality.engineering.view',
            'quality.inspection.review', 'quality.oqc.release',
            'quality.mrb.manage', 'quality.recall.initiate',
            'quality.template.manage', 'quality.spc.manage',
            'quality.quarantine.create', 'quality.quarantine.release', 'quality.defect.manage',
            'quality.capa.manage',
            'work-order.view', 'report.view', 'report.yield',
            'trace.view', 'sop.view',
            'document.view', 'document.create', 'document.submit', 'document.review',
            'ecn.view', 'ecn.review',
            'tooling.view', 'skill.view', 'org.view', 'shift.view',
            'ai.view', 'ai.anomaly', 'ai.knowledge', 'ai.vision',
            'shared.notification',
        ],

        'inspector' => [
            'work-order.view',
            'quality.view',
            'quality.inspection.view', 'quality.inspection.execute',
            'quality.quarantine.create', 'quality.defect.manage',
            'andon.view', 'andon.call',
            'tooling.view', 'skill.view', 'wip.view',
            'trace.view', 'sop.view', 'document.view',
            'report.yield', 'org.view', 'shift.view',
            'ai.view', 'ai.vision', 'ai.knowledge',
            'shared.notification',
        ],

        'document_controller' => [
            'document.view', 'document.publish', 'document.acknowledge',
            'sop.view', 'quality.view', 'quality.inspection.view',
            'org.view',
            'ai.view', 'ai.knowledge',
            'shared.notification',
        ],

        'calibration_tech' => [
            'equipment.view', 'tooling.view', 'calibration.execute',
            'quality.inspection.view', 'quality.engineering.view',
            'document.view', 'sop.view', 'org.view', 'shift.view',
            'ai.view', 'ai.knowledge',
            'shared.notification',
        ],

        // 系统管理员：只做后台，不持有任何前台业务权限
        'admin' => [
            'system.manage', 'system.user', 'system.role', 'system.org',
            'system.audit', 'system.backup', 'system.integration',
            'shared.notification',
        ],
    ];

    public function run(): void
    {
        $original = DB::getDefaultConnection();
        DB::setDefaultConnection('mes');

        try {
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            foreach (self::ROLES as $name => $label) {
                Role::findOrCreate($name, 'mes');
            }

            // 旧角色只保证存在，不再 syncPermissions，保留回滚能力
            foreach (self::LEGACY_ROLES as $name) {
                Role::findOrCreate($name, 'mes');
            }

            foreach (self::GRANTS as $role => $permissions) {
                Role::findByName($role, 'mes')->syncPermissions($permissions);
            }
        } finally {
            DB::setDefaultConnection($original);
        }
    }
}
