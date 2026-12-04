<?php

declare(strict_types=1);

namespace App\Modules\Mes\Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * MES 权限字典。
 *
 * 命名约定：{域}.{动作}，全部挂在 guard = mes，不与 ERP 的 permission 混用。
 * 权限按岗位分工切分：除 shared.notification 等通用共享权限外，各岗位权限互不重叠。
 */
class PermissionSeeder extends Seeder
{
    /** 权限名 => 中文说明 */
    public const PERMISSIONS = [
        // 主数据（生产基础资料，计划/班组长只读）
        'master.view' => '查看生产主数据',
        'master.manage' => '维护生产主数据',

        // 工单与排产
        'work-order.view' => '查看工单',
        'work-order.create' => '创建工单',
        'work-order.release' => '下达工单',
        'work-order.dispatch' => '派工',
        'schedule.view' => '查看排产计划',

        // 作业执行
        'report.create' => '生产报工',
        'report.view' => '查看报工记录',
        'issue.manage' => '物料领用发料',
        'receipt.view' => '查看完工入库',
        'trace.view' => '批次追溯查看',
        'sop.view' => '工艺文件查看',
        'kanban.view' => '车间看板查看',

        // 安灯（现场异常呼叫与响应）
        'andon.view' => '查看安灯看板与发起呼叫',
        'andon.manage' => '响应/解决/升级安灯呼叫',

        // 工装量具（P1）
        'tooling.view' => '查看工装/模具/夹具/量具台账',
        'tooling.manage' => '建账/编辑/登记校准保养使用履历',

        // 人员资质与技能矩阵（P1）
        'skill.view' => '查看人员技能矩阵与资质到期预警',
        'skill.manage' => '维护技能目录与人员持证记录',

        // 在制品台账（P1）
        'wip.view' => '查看工单/工序在制品台账与滞留预警',
        'wip.manage' => '记录 WIP 每日快照',

        // 多工厂 / 多车间 / 多产线（P1）
        'org.view' => '查看工厂/车间/产线组织与组织视角',
        'org.manage' => '维护工厂/车间/产线及工作中心归属',

        // 排班与交接班（P1）
        'shift.view' => '查看排班表与交接班记录',
        'shift.manage' => '维护排班、发起交接与处理交接事项',
        'shift.confirm' => '接班确认交接班',

        // 质量
        'quality.view' => '查看检验',
        'quality.manage' => '检验判定与不良处置',

        // 设备
        'equipment.view' => '查看设备',
        'equipment.manage' => '设备点检与报修',

        // 能源与环境监控（P2）
        'energy.view' => '查看水电汽能耗与环境温湿度/洁净度',
        'energy.manage' => '手工补录能耗与环境读数',

        // 工单成本归集（P2）
        'cost.view' => '查看工单成本归集与成本分析',
        'cost.manage' => '维护工作中心费率与工单费用条目',

        // 文档受控与电子签名（P2）
        'document.view' => '查看受控文档、版本与签名台账',
        'document.manage' => '新建受控版本、提交审批',
        'document.approve' => '批准、驳回与作废受控文档',

        // 合规追溯与召回演练（P2）
        'recall.view' => '查看召回演练与影响范围清单',
        'recall.manage' => '发起与关闭召回演练',

        // AI 辅助（P2）
        'ai.view' => '查看 AI 辅助分析中心与历史结论',
        'ai.schedule' => '生成排产建议',
        'ai.anomaly' => '生成设备/质量/交付异常预测',
        'ai.knowledge' => '使用知识问答检索 SOP 与实时数据',
        'ai.vision' => '上传图片做视觉质检预检',

        // 报表（按岗位相关统计拆分）
        'report.output' => '产量趋势报表',
        'report.yield' => '良率分析报表',
        'report.labor' => '工时效率报表',
        'report.oee' => 'OEE 报表',

        // 数据导入
        'import.run' => '执行 Excel 导入',

        // 后台与共享
        'system.manage' => '系统与账号管理',
        'shared.notification' => '查看站内通知',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (array_keys(self::PERMISSIONS) as $name) {
            Permission::findOrCreate($name, 'mes');
        }
    }
}
