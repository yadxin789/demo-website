<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 阶段占位页（S5 开发期间的中间态）。
 *
 * 作用：让导航里的每个入口都真实可达，客户点进去不会看到 404；
 * 页面上明确写出"本模块处于 M1/M2 阶段"，避免误以为系统坏了。
 * 随着各阶段完成，对应路由会逐步改指向真实控制器，本类随之缩小。
 */
class PlaceholderController extends Controller
{
    /** 路由名 → [页面标题, 计划阶段, 一句说明] */
    private const MAP = [
        'mes.kanban' => ['车间看板', 'M6', '工作中心 × 5 天排产甘特图、当班产出与异常墙。'],
        'mes.work-orders.index' => ['工单列表', 'M2', '工单号、成品、数量、状态、进度、计划日期，支持筛选与下达。'],
        'mes.work-orders.show' => ['工单详情', 'M2', '工序进度、报工记录、领料记录、检验记录四个 Tab。'],
        'mes.master.materials.index' => ['物料主数据', 'M1', 'MJ- 编码、规格、单位、分类、安全库存、现有库存。'],
        'mes.master.boms.index' => ['BOM', 'M1', '成品 → 子件清单，含用量、损耗率、行序。'],
        'mes.master.routings.index' => ['工艺路线', 'M1', '成品 → 工序序列（工序号 / 工作中心 / 标准工时 / 是否需检验）。'],
        'mes.master.work-centers.index' => ['工作中心', 'M1', '车间 / 产线、日产能（分钟）、状态。'],
        'mes.master.shifts.index' => ['班次', 'M1', '白班 / 夜班、起止时间、是否跨天。'],
        'mes.quality.inspections.index' => ['检验单', 'M4', 'IQC / IPQC / OQC 检验、判定、不良处置。'],
        'mes.equipment.index' => ['设备台账', 'M5', '设备状态、点检周期、报修记录、停机时长。'],
        'mes.import.index' => ['Excel 导入', 'M1', '物料 / BOM / 工单三套模板，上传→校验→预览→入库。'],
        'mes.system.users.index' => ['账号管理', 'M6', '班组账号、角色分配（班组长 / 质检 / 设备 / 计划）。'],

        // 后台管理 · 规划中入口（与 Shop 后台分组对齐，尚未落地真实功能）
        'mes.admin.statuses' => ['状态管理', '规划中', '账号启用 / 停用等状态字典维护，规划中。'],
        'mes.admin.ai-setup' => ['AI 开通引导与设置', '规划中', 'AI 助手开通引导、模型与密钥配置，规划中。'],
        'mes.admin.payment-setup' => ['微信/支付宝接入引导', '规划中', '支付渠道开通引导与参数配置，规划中。'],
        'mes.admin.base-data' => ['系统必备基础数据', '规划中', '编号规则、默认班次、车间日历等系统基础数据初始化，规划中。'],
        'mes.admin.monitor' => ['定时任务与队列状态', '规划中', '定时任务运行记录、队列堆积与失败任务监控，规划中。'],
        'mes.admin.backup' => ['数据库备份与恢复', '规划中', 'MES 数据库手动 / 自动备份、下载与恢复，规划中。'],
        'mes.admin.purge' => ['垃圾数据清理', '规划中', '清理历史报工、临时导入预览与过期缓存等垃圾数据，规划中。'],
        'mes.admin.trash' => ['回收站管理', '规划中', '已删除单据与主数据的查看、恢复与彻底删除，规划中。'],
        'mes.shared.chat' => ['站内聊天', '规划中', '车间群聊 / 私聊与消息通知，规划中。'],
    ];

    public function show(Request $request): View
    {
        $name = (string) $request->route()?->getName();

        // admin.* 占位后台页仅系统管理员可访问；共享占位页不限岗位
        if (str_starts_with($name, 'mes.admin.') && ! auth('mes')->user()?->hasRole('admin')) {
            abort(403, '系统页只对系统管理员开放。');
        }

        [$title, $phase, $desc] = self::MAP[$name] ?? ['该模块', '后续阶段', '本模块尚未开放。'];

        return view('mes::placeholder', [
            'title' => $title,
            'phase' => $phase,
            'desc' => $desc,
        ]);
    }
}
