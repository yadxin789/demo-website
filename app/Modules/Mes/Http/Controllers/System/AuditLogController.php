<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers\System;

use App\Modules\Mes\Http\Controllers\Controller;
use App\Modules\Mes\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 后台操作审计日志只读列表；日志由后台动作写入，页面不提供编辑或删除。
 */
class AuditLogController extends Controller
{
    public const ACTION_LABELS = [
        AuditLog::ACTION_AI_SETTINGS => 'AI 设置保存',
        AuditLog::ACTION_PAYMENT_SETTINGS => '支付配置保存',
        AuditLog::ACTION_BACKUP_CREATE => '备份创建',
        AuditLog::ACTION_BACKUP_DOWNLOAD => '备份下载',
        AuditLog::ACTION_BACKUP_RESTORE => '备份还原',
        AuditLog::ACTION_CACHE_CLEAR => '缓存清理',
        AuditLog::ACTION_HISTORY_PURGE => '历史清理',
        AuditLog::ACTION_TRASH_RESTORE => '回收站恢复',
        AuditLog::ACTION_TRASH_FORCE_DELETE => '回收站彻底删除',
        AuditLog::ACTION_MASTER_DELETE => '主数据删除',
        AuditLog::ACTION_WORK_ORDER_RELEASE => '工单下达',
        AuditLog::ACTION_PRODUCTION_REPORT => '工序报工',
        AuditLog::ACTION_MATERIAL_ISSUE => '物料发料',
        AuditLog::ACTION_INSPECTION_SUBMIT => '检验提交',
        AuditLog::ACTION_EQUIPMENT_REPAIR => '设备报修',
        AuditLog::ACTION_SHIFT_HANDOVER => '交接建单',
        AuditLog::ACTION_SHIFT_CONFIRM => '接班确认',
        AuditLog::ACTION_INTEGRATION_TOKEN_CREATE => '集成 Token 创建',
        AuditLog::ACTION_INTEGRATION_TOKEN_REVOKE => '集成 Token 撤销',
        AuditLog::ACTION_INTEGRATION_WEBHOOK_CREATE => 'Webhook 创建',
        AuditLog::ACTION_INTEGRATION_WEBHOOK_UPDATE => 'Webhook 更新',
        AuditLog::ACTION_INTEGRATION_WEBHOOK_TOGGLE => 'Webhook 启停',
        AuditLog::ACTION_INTEGRATION_WEBHOOK_TEST => 'Webhook 测试',
        AuditLog::ACTION_INTEGRATION_WEBHOOK_DELETE => 'Webhook 删除',
        AuditLog::ACTION_ENERGY_READING => '手工能耗读数',
        AuditLog::ACTION_ENVIRONMENT_READING => '手工环境读数',
        AuditLog::ACTION_EQUIPMENT_HEALTH => '设备健康阈值',
        AuditLog::ACTION_COST_ENTRY => '工单费用条目',
        AuditLog::ACTION_COST_RATE => '工作中心费率',
        AuditLog::ACTION_DOC_VERSION => '文档受控版本',
        AuditLog::ACTION_DOC_SIGN => '文档电子签名',
        AuditLog::ACTION_RECALL_DRILL => '召回演练',
        AuditLog::ACTION_AI_INSIGHT => 'AI 辅助分析',
    ];

    public function index(Request $request): View
    {
        if (! auth('mes')->user()?->hasRole('admin')) {
            abort(403, '系统页只对系统管理员开放。');
        }

        $logs = AuditLog::query()
            ->with('actor')
            ->when($request->filled('action'), fn ($q) => $q->where('action', $request->input('action')))
            ->when($request->filled('keyword'), fn ($q) => $q->where('summary', 'like', '%'.$request->input('keyword').'%'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('mes::system.admin.audit-logs', [
            'logs' => $logs,
            'actionLabels' => self::ACTION_LABELS,
        ]);
    }
}
