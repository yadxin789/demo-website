<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers;

use App\Modules\Mes\Models\AndonCall;
use App\Modules\Mes\Models\DocumentVersion;
use App\Modules\Mes\Models\Ecn;
use App\Modules\Mes\Models\Equipment;
use App\Modules\Mes\Models\FinishedReceipt;
use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Models\MaintenanceOrder;
use App\Modules\Mes\Models\MaterialIssue;
use App\Modules\Mes\Models\MrbReview;
use App\Modules\Mes\Models\Quarantine;
use App\Modules\Mes\Models\ShiftHandover;
use App\Modules\Mes\Models\SpcAlarm;
use App\Modules\Mes\Models\Tooling;
use App\Modules\Mes\Models\WorkOrder;
use App\Modules\Mes\Services\DataScope;
use App\Modules\Mes\Services\OrgScope;
use App\Modules\Mes\Services\ProductionManagerWorkbenchService;
use App\Modules\Mes\Services\RoleWorkbenchInsightsService;
use Illuminate\View\View;

/**
 * 岗位工作台（Sprint 1.5）。
 *
 * 15 个角色按主角色进入各自首屏，不再共用一张 dashboard。
 * 页面只做“与我有关”的待办和指标；所有工单/检验统计都走 DataScope。
 */
class WorkbenchController extends Controller
{
    /** workspace => [允许角色, 标题, 副标题] */
    private const MAP = [
        'pm' => [['production_manager'], '生产经理工作台', '交付、ECN、质量与异常升级'],
        'plan' => [['planner'], '计划工作台', '待下达、待排产、欠料与交期'],
        'material' => [['material_planner'], '物控工作台', '齐套、领料与库存预警'],
        'leader' => [['leader'], '班组长工作台', '派工、报工复核、安灯与交接'],
        'warehouse' => [['warehouse'], '仓管工作台', '收料、发料、入库与隔离'],
        'engineering' => [['process_engineer'], '工艺工作台', 'ECN、SOP 与试产'],
        'equipment' => [['equipment_engineer'], '设备工作台', '异常、维修验收与保养'],
        'maintenance' => [['maintenance_tech'], '维修工作台', '待接单、维修中与备件'],
        'quality' => [['quality_manager', 'quality_engineer'], '质量工作台', 'MRB、SPC、CAPA 与供应商质量'],
        'inspection' => [['inspector'], '检验工作台', '本工位待检、待提交与隔离'],
        'document' => [['document_controller'], '文控工作台', '待发布、待发放与阅读确认'],
        'calibration' => [['calibration_tech'], '计量工作台', '校准到期、失准追溯与 MSA'],
    ];

    public function show(string $workspace): View
    {
        $workspace = strtolower($workspace);
        abort_unless(isset(self::MAP[$workspace]), 404);

        [$roles, $title, $sub] = self::MAP[$workspace];
        $user = auth('mes')->user();
        abort_unless($user !== null && ($user->hasRole('admin') || $user->hasAnyRole($roles)), 403, '该工作台不属于您的岗位。');

        $data = app(DataScope::class);
        $scope = app(OrgScope::class);

        // 生产经理工作台：3+2+1 的专用首屏，不再复用通用四卡+工单表模板
        if ($workspace === 'pm') {
            return view('mes::workbench.pm', array_merge(
                app(ProductionManagerWorkbenchService::class)->build(),
                [
                    'workspace' => $workspace,
                    'title' => $title,
                    'sub' => $sub,
                    'scopeLabel' => $scope->label(),
                    'roles' => $user->getRoleNames()->all(),
                    'primaryRole' => $user->primaryRoleName(),
                ]
            ));
        }

        $orders = $data->applyWorkOrders(WorkOrder::query())
            ->with('product:id,code,name')
            ->orderByRaw("case status when 'in_progress' then 0 when 'released' then 1 when 'draft' then 2 else 3 end")
            ->orderBy('plan_end')
            ->limit(8)
            ->get();

        $pendingInspections = $data->applyInspections(Inspection::query())->whereNull('result')->count();
        $openQuarantine = Quarantine::query()->where('status', 'quarantined')->count();
        $openAndon = AndonCall::query()->whereIn('status', ['open', 'acknowledged'])->count();
        $openEcn = Ecn::query()->whereIn('status', ['draft', 'reviewing'])->count();
        $pendingDocs = DocumentVersion::query()->where('status', 'pending')->count();
        $openSpc = SpcAlarm::query()->where('status', 'open')->count();
        $pendingMrb = MrbReview::query()->whereIn('status', ['draft', 'pending', 'open'])->count();

        $cards = match ($workspace) {
            'pm' => [
                $this->card('在制工单', $data->applyWorkOrders(WorkOrder::query())->whereIn('status', ['released', 'in_progress'])->count(), 'mes.work-orders.index', 'fa-industry', 'primary'),
                $this->card('待生效 ECN', Ecn::query()->whereIn('status', ['draft', 'reviewing'])->count(), 'mes.master.ecns.index', 'fa-code-branch', 'warning'),
                $this->card('待检批次', $pendingInspections, 'mes.quality.inspections.index', 'fa-clipboard-check', 'info'),
                $this->card('未关闭安灯', $openAndon, 'mes.andon.index', 'fa-tower-broadcast', 'danger'),
            ],
            'plan' => [
                $this->card('草稿工单', $data->applyWorkOrders(WorkOrder::query())->where('status', 'draft')->count(), 'mes.work-orders.index', 'fa-file-pen', 'secondary'),
                $this->card('已下达未开工', $data->applyWorkOrders(WorkOrder::query())->where('status', 'released')->count(), 'mes.work-orders.index', 'fa-play', 'primary'),
                $this->card('排产记录', \App\Modules\Mes\Models\ApsSchedule::query()->count(), 'mes.aps.index', 'fa-calendar-days', 'info'),
                $this->card('交期预警', $data->applyWorkOrders(WorkOrder::query())->whereNotNull('plan_end')->where('plan_end', '<', now()->addDays(3))->count(), 'mes.work-orders.index', 'fa-triangle-exclamation', 'warning'),
            ],
            'material' => [
                $this->card('待发料', MaterialIssue::query()->whereIn('status', ['draft', 'partial'])->count(), 'mes.issues.index', 'fa-boxes-packing', 'primary'),
                $this->card('已发料', MaterialIssue::query()->where('status', 'issued')->count(), 'mes.issues.index', 'fa-check', 'success'),
                $this->card('待检批次', $pendingInspections, 'mes.quality.inspections.index', 'fa-clipboard-check', 'info'),
                $this->card('隔离库存', $openQuarantine, 'mes.quality.quarantines.index', 'fa-ban', 'danger'),
            ],
            'leader' => [
                $this->card('待派工序', $this->pendingOperations(), 'mes.work-orders.index', 'fa-diagram-project', 'primary'),
                $this->card('未关闭安灯', $openAndon, 'mes.andon.index', 'fa-tower-broadcast', 'danger'),
                $this->card('待确认交接', ShiftHandover::query()->where('status', 'pending')->count(), 'mes.shifts.handovers.index', 'fa-arrows-rotate', 'warning'),
                $this->card('在制工单', $data->applyWorkOrders(WorkOrder::query())->whereIn('status', ['released', 'in_progress'])->count(), 'mes.work-orders.index', 'fa-industry', 'info'),
            ],
            'warehouse' => [
                $this->card('今日入库', FinishedReceipt::query()->where('received_at', '>=', now()->startOfDay())->count(), 'mes.receipts.index', 'fa-arrow-down-to-square', 'primary'),
                $this->card('待发料', MaterialIssue::query()->whereIn('status', ['draft', 'partial'])->count(), 'mes.issues.index', 'fa-boxes-packing', 'warning'),
                $this->card('待检批次', $pendingInspections, 'mes.quality.inspections.index', 'fa-clipboard-check', 'info'),
                $this->card('隔离库存', $openQuarantine, 'mes.quality.quarantines.index', 'fa-ban', 'danger'),
            ],
            'engineering' => [
                $this->card('草稿 ECN', Ecn::query()->where('status', 'draft')->count(), 'mes.master.ecns.index', 'fa-file-circle-plus', 'secondary'),
                $this->card('待生效 ECN', Ecn::query()->where('status', 'reviewing')->count(), 'mes.master.ecns.index', 'fa-code-branch', 'warning'),
                $this->card('待发布文档', $pendingDocs, 'mes.documents.index', 'fa-file-shield', 'primary'),
                $this->card('BOM 版本', \App\Modules\Mes\Models\Bom::query()->count(), 'mes.master.boms.index', 'fa-layer-group', 'info'),
            ],
            'equipment' => [
                $this->card('设备异常', $data->applyEquipments(Equipment::query())->whereIn('status', ['repairing', 'scrapped'])->count(), 'mes.equipment.index', 'fa-screwdriver-wrench', 'danger'),
                $this->card('维修中工单', MaintenanceOrder::query()->where('status', 'in_progress')->count(), 'mes.maintenance.orders', 'fa-wrench', 'warning'),
                $this->card('保养待办', MaintenanceOrder::query()->where('status', 'pending')->count(), 'mes.maintenance.orders', 'fa-calendar-check', 'primary'),
                $this->card('设备台账', $data->applyEquipments(Equipment::query())->count(), 'mes.equipment.index', 'fa-server', 'info'),
            ],
            'maintenance' => [
                $this->card('待接单', MaintenanceOrder::query()->where('status', 'pending')->count(), 'mes.maintenance.orders', 'fa-inbox', 'warning'),
                $this->card('维修中', MaintenanceOrder::query()->where('status', 'in_progress')->count(), 'mes.maintenance.orders', 'fa-wrench', 'primary'),
                $this->card('设备异常', $data->applyEquipments(Equipment::query())->whereIn('status', ['repairing', 'scrapped'])->count(), 'mes.equipment.index', 'fa-triangle-exclamation', 'danger'),
                $this->card('已完成', MaintenanceOrder::query()->where('status', 'done')->count(), 'mes.maintenance.orders', 'fa-circle-check', 'success'),
            ],
            'quality' => [
                $this->card('待判定检验', $pendingInspections, 'mes.quality.inspections.index', 'fa-clipboard-check', 'primary'),
                $this->card('待评审 MRB', $pendingMrb, 'mes.quality.mrb.index', 'fa-people-group', 'warning'),
                $this->card('SPC 告警', $openSpc, 'mes.quality.spc.index', 'fa-chart-line', 'danger'),
                $this->card('隔离库存', $openQuarantine, 'mes.quality.quarantines.index', 'fa-ban', 'info'),
            ],
            'inspection' => [
                $this->card('待判定检验', $pendingInspections, 'mes.quality.inspections.index', 'fa-clipboard-check', 'primary'),
                $this->card('待提交 OQC', Inspection::query()->where('type', 'OQC')->whereNull('result')->count(), 'mes.quality.inspections.index', 'fa-paper-plane', 'warning'),
                $this->card('隔离库存', $openQuarantine, 'mes.quality.quarantines.index', 'fa-ban', 'danger'),
                $this->card('SPC 告警', $openSpc, 'mes.quality.spc.index', 'fa-chart-line', 'info'),
            ],
            'document' => [
                $this->card('待审批文档', $pendingDocs, 'mes.documents.index', 'fa-file-circle-check', 'primary'),
                $this->card('待阅读确认', DocumentVersion::query()->where('status', 'effective')->whereDoesntHave('signatures', fn ($q) => $q->where('action', 'acknowledge'))->count(), 'mes.documents.signatures', 'fa-signature', 'warning'),
                $this->card('生效文档', DocumentVersion::query()->where('status', 'effective')->count(), 'mes.documents.index', 'fa-file-shield', 'success'),
                $this->card('已作废', DocumentVersion::query()->where('status', 'obsolete')->count(), 'mes.documents.index', 'fa-box-archive', 'secondary'),
            ],
            'calibration' => [
                $this->card('30 天内到期', Tooling::query()->whereNotNull('next_calibration_at')->where('next_calibration_at', '<=', now()->addDays(30))->count(), 'mes.master.toolings.index', 'fa-gauge-high', 'warning'),
                $this->card('已过期', Tooling::query()->where('status', 'expired')->count(), 'mes.master.toolings.index', 'fa-ban', 'danger'),
                $this->card('量具台账', Tooling::query()->count(), 'mes.master.toolings.index', 'fa-ruler-combined', 'primary'),
                $this->card('待检批次', $pendingInspections, 'mes.quality.inspections.index', 'fa-clipboard-check', 'info'),
            ],
        };

        return view('mes::workbench.show', [
            'workspace' => $workspace,
            'title' => $title,
            'sub' => $sub,
            'cards' => $cards,
            'orders' => $orders,
            'insights' => app(RoleWorkbenchInsightsService::class)->build($workspace),
            'scopeLabel' => $scope->label(),
            'roles' => $user->getRoleNames()->all(),
            'primaryRole' => $user->primaryRoleName(),
        ]);
    }

    private function pendingOperations(): int
    {
        return \App\Modules\Mes\Models\WorkOrderOperation::query()
            ->where('status', 'pending')
            ->whereHas('workOrder', fn ($q) => app(DataScope::class)->applyWorkOrders($q))
            ->count();
    }

    /** @return array{label:string,value:int,route:string,icon:string,tone:string} */
    private function card(string $label, int $value, string $route, string $icon, string $tone): array
    {
        return compact('label', 'value', 'route', 'icon', 'tone');
    }
}
