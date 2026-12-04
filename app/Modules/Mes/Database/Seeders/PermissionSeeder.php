<?php

declare(strict_types=1);

namespace App\Modules\Mes\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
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
        'master.manage' => '维护生产主数据（旧码，Sprint 1 过渡）',

        // 工程主数据写权限（Sprint 1：从 master.view 拆出，避免查看即可写）
        'engineering.material.manage' => '维护物料主数据',
        'engineering.bom.manage' => '维护 BOM',
        'engineering.routing.manage' => '维护工艺路线',
        'engineering.workcenter.manage' => '维护工作中心',
        'engineering.shift.manage' => '维护班次',

        // 工单与排产
        'work-order.view' => '查看工单',
        'work-order.create' => '创建工单',
        'work-order.update' => '修改工单',
        'work-order.release' => '下达工单',
        'work-order.dispatch' => '派工',
        'work-order.change' => '发起工单变更/插单',
        'work-order.close' => '关单',
        'schedule.view' => '查看排产计划',

        // 工程变更（Sprint 1：从 master.manage 拆出）
        'ecn.view' => '查看 ECN',
        'ecn.create' => '创建 ECN',
        'ecn.submit' => '提交 ECN 评审',
        'ecn.review' => 'ECN 会签/评审',
        'ecn.approve' => '批准/驳回 ECN',
        'ecn.apply' => 'ECN 生效',

        // 作业执行
        'report.create' => '生产报工',
        'report.view' => '查看报工记录',
        'issue.manage' => '物料领用发料',
        'receipt.view' => '查看完工入库',
        'receipt.create' => '完工入库',
        'receipt.close' => '关单确认',
        'scan.execute' => '扫码采集/批次绑定',
        'trace.view' => '批次追溯查看',
        'sop.view' => '工艺文件查看',
        'kanban.view' => '车间看板查看',

        // 安灯（现场异常呼叫与响应）
        'andon.view' => '查看安灯看板',
        'andon.call' => '发起安灯呼叫',
        'andon.respond' => '响应安灯呼叫',
        'andon.close' => '关闭安灯呼叫',
        'andon.manage' => '响应/解决/升级安灯呼叫（旧码，Sprint 1 过渡）',

        // 工装量具（P1）
        'tooling.view' => '查看工装/模具/夹具/量具台账',
        'tooling.manage' => '建账/编辑/登记校准保养使用履历',

        // 人员资质与技能矩阵（P1）
        'skill.view' => '查看人员技能矩阵与资质到期预警',
        'skill.manage' => '维护技能目录与人员持证记录（旧码，Sprint 1 过渡）',
        'skill.verify' => '现场技能验证（不签发证书）',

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
        'quality.view' => '查看检验（旧码，Sprint 1 过渡）',
        'quality.manage' => '检验判定与不良处置（旧码，Sprint 1 过渡）',
        'quality.inspection.view' => '查看检验单',
        'quality.engineering.view' => '查看质量工程/SPC/MRB/召回',
        'quality.inspection.execute' => '执行 IQC/IPQC/OQC 检验',
        'quality.inspection.review' => '复核/改判检验结果',
        'quality.oqc.release' => 'OQC 放行复核/放行',
        'quality.mrb.manage' => '发起/主持 MRB',
        'quality.mrb.approve' => '批准 MRB 结论',
        'quality.recall.initiate' => '发起召回演练',
        'quality.recall.approve' => '批准/关闭召回演练',
        'quality.concession.approve' => '批准让步接收',
        'quality.template.manage' => '维护检验模板/AQL',
        'quality.spc.manage' => 'SPC 参数与告警处置',
        'quality.quarantine.manage' => '隔离/释放不合格品（旧码，Sprint 1 过渡）',
        'quality.quarantine.create' => '创建不合格品隔离单',
        'quality.quarantine.release' => '释放/处置不合格品',
        'quality.defect.manage' => '不良登记与处置',
        'quality.capa.manage' => '发起/执行 CAPA',
        'quality.capa.approve' => '批准关闭 CAPA',

        // 设备
        'equipment.view' => '查看设备',
        'equipment.manage' => '设备台账/点检/报修',
        'maintenance.execute' => '点检/保养/维修执行',
        'maintenance.approve' => '维修关单/验收',
        'calibration.execute' => '校准执行',
        'calibration.approve' => '校准结果批准',
        'tooling.design' => '工装/夹具设计维护',

        // 能源与环境监控（P2）
        'energy.view' => '查看水电汽能耗与环境温湿度/洁净度',
        'energy.manage' => '手工补录能耗与环境读数',

        // 工单成本归集（P2）
        'cost.view' => '查看工单成本归集与成本分析',
        'cost.manage' => '维护工作中心费率与工单费用条目',

        // 文档受控与电子签名（P2）
        'document.view' => '查看受控文档、版本与签名台账',
        'document.manage' => '新建受控版本、提交审批（旧码，Sprint 1 过渡）',
        'document.create' => '新建受控文档草稿',
        'document.submit' => '提交文档审批',
        'document.review' => '评审文档内容',
        'document.approve' => '批准、驳回受控文档',
        'document.publish' => '发布/发放/回收受控文档',
        'document.acknowledge' => '阅读确认/培训签收',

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
        'system.manage' => '系统与账号管理（旧码，Sprint 1 过渡）',
        'system.user' => '用户账号管理',
        'system.role' => '角色权限管理',
        'system.org' => '组织/岗位管理',
        'system.audit' => '审计日志查看',
        'system.backup' => '备份/恢复',
        'system.integration' => '接口/Token 管理',
        'shared.notification' => '查看站内通知',
    ];

    public function run(): void
    {
        $original = DB::getDefaultConnection();
        DB::setDefaultConnection('mes');

        try {
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            foreach (array_keys(self::PERMISSIONS) as $name) {
                Permission::findOrCreate($name, 'mes');
            }
        } finally {
            DB::setDefaultConnection($original);
        }
    }
}
