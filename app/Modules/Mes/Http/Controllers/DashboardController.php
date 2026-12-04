<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers;

use App\Modules\Mes\Models\Defect;
use App\Modules\Mes\Models\Equipment;
use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Models\ProductionReport;
use App\Modules\Mes\Models\WorkOrder;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/**
 * 车间工作台（M0 版：真实查询，空库也照常渲染）。
 *
 * KPI 口径：
 *   在制工单 = status in (released, in_progress)
 *   今日报工 = production_reports 今日 ok_qty 合计
 *   今日不良 = 今日 defect_qty 合计，良率 = ok / (ok + defect)
 *   设备异常 = equipments.status in (repairing, scrapped)
 */
class DashboardController extends Controller
{
    public function index(): View|\Illuminate\Http\RedirectResponse
    {
        $user = auth('mes')->user();

        // 系统管理员只做后台管理，不进入前台车间工作台
        if ($user?->hasRole('admin')) {
            return redirect()->route('mes.system.users.index');
        }

        // 15 角色默认落点（P0）：没有专属工作台前，先落到本岗位主页面
        $landing = match ($user?->primaryRoleName()) {
            'operator' => 'mes.my-tasks.index',
            'inspector' => 'mes.quality.inspections.index',
            'warehouse' => 'mes.receipts.index',
            'document_controller' => 'mes.documents.index',
            'calibration_tech', 'equipment_engineer' => 'mes.equipment.index',
            'maintenance_tech' => 'mes.maintenance.orders',
            'process_engineer' => 'mes.master.boms.index',
            'material_planner' => 'mes.issues.index',
            'planner' => 'mes.aps.index',
            'quality_manager', 'quality_engineer' => 'mes.quality.inspections.index',
            default => null,
        };

        if ($landing !== null && Route::has($landing) && ! request()->boolean('stay')) {
            return redirect()->route($landing);
        }

        $today = now()->startOfDay();

        $inProgress = WorkOrder::query()->whereIn('status', ['released', 'in_progress'])->count();
        $todayOk = (float) ProductionReport::query()->where('reported_at', '>=', $today)->sum('ok_qty');
        $todayNg = (float) ProductionReport::query()->where('reported_at', '>=', $today)->sum('defect_qty');
        $yield = ($todayOk + $todayNg) > 0 ? round($todayOk / ($todayOk + $todayNg) * 100, 1) : 0.0;

        $openDefects = Defect::query()->where('status', 'open')->count();
        $equipIssues = Equipment::query()->whereIn('status', ['repairing', 'scrapped'])->count();

        // 质检待办：还没判定的检验单，按工单交期排
        $pendingInspections = Inspection::query()
            ->with(['workOrder:id,order_no,plan_end,product_material_id', 'workOrder.product:id,name', 'template:id,code,name'])
            ->whereNull('result')
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        $orders = WorkOrder::query()
            ->with('product')
            ->orderByRaw("case status when 'in_progress' then 0 when 'released' then 1 when 'draft' then 2 else 3 end")
            ->orderBy('plan_end')
            ->limit(8)
            ->get();

        return view('mes::dashboard', [
            'inProgress' => $inProgress,
            'todayOk' => $todayOk,
            'yield' => $yield,
            'openDefects' => $openDefects,
            'equipIssues' => $equipIssues,
            'pendingInspections' => $pendingInspections,
            'orders' => $orders,
            'canWorkOrder' => $user?->hasPermissionTo('work-order.view', 'mes') ?? false,
            'canQuality' => $user?->hasPermissionTo('quality.view', 'mes') ?? false,
            'canEquipment' => $user?->hasPermissionTo('equipment.view', 'mes') ?? false,
        ]);
    }
}
