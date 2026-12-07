<?php

declare(strict_types=1);

namespace App\Modules\Mes\Database\Seeders;

use App\Modules\Mes\Models\AndonCall;
use App\Modules\Mes\Models\Defect;
use App\Modules\Mes\Models\Equipment;
use App\Modules\Mes\Models\FinishedReceipt;
use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Models\MaintenanceOrder;
use App\Modules\Mes\Models\MaintenancePlan;
use App\Modules\Mes\Models\Material;
use App\Modules\Mes\Models\MaterialIssue;
use App\Modules\Mes\Models\MrbReview;
use App\Modules\Mes\Models\ProductionReport;
use App\Modules\Mes\Models\Quarantine;
use App\Modules\Mes\Models\Shift;
use App\Modules\Mes\Models\SpcAlarm;
use App\Modules\Mes\Models\User;
use App\Modules\Mes\Models\WorkOrder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 工作台演示数据回填（2026-12）。
 *
 * DemoSeeder 只给每张工单生成 1–3 条报工，日期集中在昨天/今天，
 * 生产经理的 14 天趋势图会显得空。这里按工单计划窗口把「已完成数量」
 * 回填到近 14 天，报工合计仍等于工单完成数，不改变业务口径。
 *
 * 只处理 in_progress / completed 工单；可重复执行。
 */
class WorkbenchDemoSeeder extends Seeder
{
    public function run(): void
    {
        $original = DB::getDefaultConnection();
        DB::setDefaultConnection('mes');

        try {
            $this->seedReports();
            $this->spreadInspectionDates();
            $this->seedAndon();
            $this->seedRepairs();
            $this->seedMaintenanceDemo();
            $this->seedRoleWorkbenchData();
        } finally {
            DB::setDefaultConnection($original);
        }
    }

    private function seedReports(): void
    {
        $today = now()->startOfDay();
        $floor = $today->copy()->subDays(13);
        $shiftId = Shift::query()->value('id');
        $leadId = User::query()->where('username', '陈刚')->value('id')
            ?? User::query()->value('id');

        $orders = WorkOrder::query()
            ->whereIn('status', ['in_progress', 'completed'])
            ->with(['operations' => fn ($q) => $q->orderByDesc('op_no')])
            ->get();

        foreach ($orders as $order) {
            $done = (float) $order->done_qty;
            if ($done <= 0) {
                continue;
            }

            /** @var \App\Modules\Mes\Models\WorkOrderOperation|null $op */
            $op = $order->operations->first();
            if ($op === null) {
                continue;
            }

            $start = $order->plan_start?->copy()->startOfDay() ?? $floor->copy();
            $end = $order->plan_end?->copy()->startOfDay() ?? $today->copy();
            if ($end->gt($today)) {
                $end = $today->copy();
            }
            if ($start->gt($end)) {
                $start = $end->copy()->subDays(6);
            }
            if ($start->lt($floor)) {
                $start = $floor->copy();
            }

            $days = max(1, (int) $start->diffInDays($end) + 1);
            $weights = [];
            for ($i = 0; $i < $days; $i++) {
                // 轻微波动，避免 14 天完全一条直线
                $weights[] = 0.85 + (($i * 7 + $order->id) % 5) * 0.08;
            }
            $weightTotal = array_sum($weights);

            $defectTotal = (float) $order->defect_qty;
            $remainingOk = $done;
            $remainingNg = $defectTotal;

            $order->reports()->delete();

            for ($i = 0; $i < $days; $i++) {
                $isLast = $i === $days - 1;
                $ratio = $weightTotal > 0 ? $weights[$i] / $weightTotal : 1 / $days;
                $ok = $isLast ? $remainingOk : floor($done * $ratio);
                $ng = $isLast ? $remainingNg : floor($defectTotal * $ratio);

                if ($ok <= 0 && $ng <= 0) {
                    continue;
                }

                $minutes = (int) max(15, round(($ok + $ng) * (float) ($op->std_minutes ?: 2)));

                ProductionReport::query()->create([
                    'work_order_id' => $order->id,
                    'operation_id' => $op->id,
                    'user_id' => $leadId,
                    'shift_id' => $shiftId,
                    'ok_qty' => $ok,
                    'defect_qty' => $ng,
                    'minutes' => $minutes,
                    'reported_at' => $start->copy()->addDays($i)->setTime(10 + ($i % 6), 10),
                    'remark' => '生产经理工作台演示回填',
                ]);

                $remainingOk -= $ok;
                $remainingNg -= $ng;
            }
        }
    }

    /** 把已判定检验单的检验时间铺到近 14 天，避免一次合格率 spark 只有最后一天。 */
    private function spreadInspectionDates(): void
    {
        $today = now()->startOfDay();
        $rows = Inspection::query()
            ->whereNotNull('result')
            ->orderBy('id')
            ->get();

        foreach ($rows as $i => $inspection) {
            $inspection->forceFill([
                'inspected_at' => $today->copy()
                    ->subDays(13 - ($i % 14))
                    ->setTime(8 + ($i % 7), 20),
            ])->save();
        }

        // 不合格批放在最近两天，避免 spark 全是 100% 掩盖问题
        $fail = $rows->firstWhere('result', 'fail');
        if ($fail) {
            $fail->forceFill(['inspected_at' => $today->copy()->subDay()->setTime(10, 20)])->save();
        }
    }

    /** 给生产经理首屏补 6 起不同状态的安灯，保证闭环率不是 0。 */
    private function seedAndon(): void
    {
        $today = now()->startOfDay();
        if (AndonCall::query()->whereBetween('called_at', [$today->copy()->subDays(6), $today->copy()->endOfDay()])->exists()) {
            return;
        }

        $orders = WorkOrder::query()
            ->whereIn('status', ['in_progress', 'released'])
            ->with(['operations' => fn ($q) => $q->orderBy('op_no')])
            ->orderBy('id')
            ->limit(6)
            ->get();
        if ($orders->isEmpty()) {
            return;
        }

        $caller = User::query()->where('username', '陈刚')->value('id') ?? User::query()->value('id');
        $responder = User::query()->where('username', '王磊')->value('id') ?? $caller;
        $defs = [
            ['critical', 'open', 1, '贴片机突然停机', 'A1 贴片机报警，产线已停线等待处理。'],
            ['high', 'open', 2, '焊接质量异常', '连续 3 块板出现连锡，需质量与工艺到场。'],
            ['high', 'acknowledged', 3, '物料未按时到位', '工单齐套缺 2 个物料，班组长已呼叫物控。'],
            ['medium', 'acknowledged', 4, '设备换型超时', '换型调试超过标准工时，影响后续排产。'],
            ['medium', 'resolved', 5, '测试工位卡料', '测试工位卡料，已清理并恢复生产。'],
            ['low', 'resolved', 6, '工装定位偏差', '工装定位销磨损，已更换并复核首件。'],
        ];

        foreach ($defs as $i => [$severity, $status, $daysAgo, $title, $description]) {
            $order = $orders[$i % $orders->count()];
            $op = $order->operations->first();
            $calledAt = $today->copy()->subDays($daysAgo)->setTime(9 + $i, 15);
            $ackAt = $status === 'open' ? null : $calledAt->copy()->addMinutes(10 + $i);
            $resolvedAt = $status === 'resolved' ? $calledAt->copy()->addMinutes(45 + $i * 10) : null;

            AndonCall::query()->updateOrCreate(
                ['call_no' => sprintf('ANDON-DEMO-%04d', $i + 1)],
                [
                    'source_type' => 'work_order',
                    'work_order_id' => $order->id,
                    'equipment_id' => null,
                    'work_center_id' => $op?->work_center_id,
                    'station' => 'A1',
                    'title' => $title,
                    'description' => $description,
                    'severity' => $severity,
                    'status' => $status,
                    'caller_id' => $caller,
                    'responder_id' => $status === 'open' ? null : $responder,
                    'resolution' => $status === 'resolved' ? '现场处理完成，已恢复生产。' : null,
                    'called_at' => $calledAt,
                    'acknowledged_at' => $ackAt,
                    'resolved_at' => $resolvedAt,
                    'response_minutes' => $ackAt ? (int) $calledAt->diffInMinutes($ackAt) : null,
                    'escalated' => $severity === 'critical',
                    'escalation_level' => $severity === 'critical' ? 1 : 0,
                    'escalated_at' => $severity === 'critical' ? $calledAt->copy()->addMinutes(30) : null,
                    'source' => 'demo',
                ]
            );
        }
    }

    /** 给停机 Pareto 补近 14 天的设备停机记录。 */
    private function seedRepairs(): void
    {
        $today = now()->startOfDay();
        $start = $today->copy()->subDays(13);

        $count = DB::connection('mes')->table('equipment_repairs')
            ->whereBetween('created_at', [$start, $today->copy()->endOfDay()])
            ->count();
        $days = DB::connection('mes')->table('equipment_repairs')
            ->whereBetween('created_at', [$start, $today->copy()->endOfDay()])
            ->selectRaw('COUNT(DISTINCT date(created_at)) as days')
            ->value('days');
        if ($count >= 5 && (int) $days >= 5) {
            return;
        }

        $equipmentIds = Equipment::query()->pluck('id')->all();
        if ($equipmentIds === []) {
            return;
        }

        $defs = [
            [90, 'MECH', '主轴异响'],
            [45, 'ELEC', '传感器信号丢失'],
            [120, 'CHANGE', '换型调试超时'],
            [30, 'MATERIAL', '缺料待机'],
            [180, 'MECH', '导轨卡滞'],
            [60, 'TOOL', '刀具磨损更换'],
            [75, 'PROGRAM', '程序参数异常'],
            [150, 'ELEC', '驱动器报警'],
        ];

        $rows = [];
        foreach ($defs as $i => [$minutes, $reason, $fault]) {
            $at = $start->copy()->addDays($i * 2)->setTime(8 + ($i % 4), 30);
            $rows[] = [
                'equipment_id' => $equipmentIds[$i % count($equipmentIds)],
                'fault_desc' => $fault,
                'downtime_reason' => $reason,
                'reported_by' => null,
                'handler_id' => null,
                'down_minutes' => $minutes,
                'downtime_start' => $at,
                'downtime_end' => $at->copy()->addMinutes($minutes),
                'fixed_at' => $at->copy()->addMinutes($minutes),
                'status' => 'fixed',
                'source' => 'demo',
                'created_at' => $at,
                'updated_at' => $at,
            ];
        }

        DB::connection('mes')->table('equipment_repairs')->insert($rows);
    }

    /**
     * 其余岗位工作台的演示数据：
     * - 把领料单日期铺开，避免物控/仓管趋势只有今天一根柱；
     * - 补成品入库，避免“今日入库 / 入库 vs 出库”全为 0；
     * - 补隔离、MRB、SPC，避免质量工作台四张卡只有待检有数。
     */
    /** 维修工作台：生产演示库里补保养计划和维修工单，避免页面全空。 */
    private function seedMaintenanceDemo(): void
    {
        $equipment = Equipment::query()->orderBy('id')->limit(4)->get();
        if ($equipment->count() < 4) {
            return;
        }

        $today = now()->startOfDay();
        $plans = [];
        foreach ($equipment->take(3)->values() as $i => $eq) {
            $plan = MaintenancePlan::query()
                ->where('equipment_id', $eq->id)
                ->orderBy('id')
                ->first();

            if ($plan === null) {
                $plan = MaintenancePlan::query()->create([
                    'code' => 'MP-DEMO-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                    'name' => $eq->name.' 月度保养',
                    'equipment_id' => $eq->id,
                    'cycle_days' => 30,
                    'standard_minutes' => 60,
                    'last_done_at' => $today->copy()->subDays(28 - $i * 3),
                    'next_due_at' => $today->copy()->addDays([-2, 3, 12][$i]),
                    'is_active' => true,
                ]);
            }

            $plans[] = $plan;
        }

        foreach ([
            ['MO-2026-9003', 0, 'pending', -1],
            ['MO-2026-9004', 1, 'in_progress', -2],
            ['MO-2026-9005', 2, 'pending', 14],
            ['MO-2026-9006', 3, 'done', -6],
        ] as $i => [$no, $equipmentIndex, $status, $dueOffset]) {
            $plan = $plans[$equipmentIndex] ?? null;
            MaintenanceOrder::query()->updateOrCreate(
                ['order_no' => $no],
                [
                    'plan_id' => $plan?->id,
                    'equipment_id' => $equipment[$equipmentIndex]->id,
                    'type' => $i === 3 ? 'cm' : 'pm',
                    'status' => $status,
                    'due_at' => $today->copy()->addDays($dueOffset),
                    'done_at' => $status === 'done' ? $today->copy()->subDays(6) : null,
                    'assignee_id' => null,
                    'cost_hours' => $status === 'done' ? 1.5 : 0,
                    'remark' => '岗位工作台演示数据',
                ]
            );
        }
    }

    private function seedRoleWorkbenchData(): void
    {
        $this->spreadIssueDates();
        $this->seedFinishedReceipts();
        $this->seedQualityFlow();
    }

    private function spreadIssueDates(): void
    {
        $today = now()->startOfDay();
        foreach (MaterialIssue::query()->orderBy('id')->get() as $i => $issue) {
            $at = $today->copy()->subDays(13 - ($i % 14))->setTime(9 + ($i % 5), 20);
            $issuedAt = $issue->status === 'issued' ? $at->copy()->addMinutes(40) : null;

            DB::connection('mes')->table('material_issues')->where('id', $issue->id)->update([
                'created_at' => $issue->status === 'issued' ? $at : $today->copy()->setTime(9, 20),
                'updated_at' => $at,
                'issued_at' => $issuedAt,
            ]);
        }
    }

    private function seedFinishedReceipts(): void
    {
        if (FinishedReceipt::query()->exists()) {
            return;
        }

        $today = now()->startOfDay();
        $orders = WorkOrder::query()
            ->whereIn('status', ['completed', 'in_progress'])
            ->orderBy('id')
            ->get();
        if ($orders->isEmpty()) {
            return;
        }

        $fallbackMaterial = Material::query()->value('id');
        $receiver = User::query()->value('id');

        for ($i = 0; $i < 8; $i++) {
            $order = $orders[$i % $orders->count()];
            $materialId = $order->product_material_id ?: $fallbackMaterial;
            if ($materialId === null) {
                continue;
            }

            FinishedReceipt::query()->updateOrCreate(
                ['receipt_no' => sprintf('FR-DEMO-%04d', $i + 1)],
                [
                    'work_order_id' => $order->id,
                    'material_id' => $materialId,
                    'lot_no' => sprintf('LOT-DEMO-%04d', $i + 1),
                    'qty' => 40 + $i * 8,
                    'warehouse' => $i % 2 === 0 ? '成品库 A' : '成品库 B',
                    'received_by' => $receiver,
                    'received_at' => $today->copy()->subDays(7 - $i)->setTime(10 + ($i % 5), 15),
                    'remark' => '岗位工作台演示入库',
                ]
            );
        }
    }

    private function seedQualityFlow(): void
    {
        $qualityUser = User::query()
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['quality_manager', 'quality_engineer']))
            ->value('id') ?? User::query()->value('id');
        $memberIds = User::query()->orderBy('id')->limit(3)->pluck('id')->all();

        $defects = Defect::query()
            ->with('workOrder:id,product_material_id')
            ->orderBy('id')
            ->limit(2)
            ->get();
        $inspection = Inspection::query()->orderBy('id')->first();

        $quarantines = [];
        foreach ($defects as $i => $defect) {
            $quarantines[] = Quarantine::query()->updateOrCreate(
                ['quarantine_no' => sprintf('Q-DEMO-%04d', $i + 1)],
                [
                    'source_type' => 'defect',
                    'defect_id' => $defect->id,
                    'inspection_id' => $inspection?->id,
                    'lot_no' => sprintf('LOT-Q-DEMO-%04d', $i + 1),
                    'work_order_id' => $defect->work_order_id,
                    'material_id' => $defect->workOrder?->product_material_id,
                    'qty' => 8 + $i * 4,
                    'unit' => '件',
                    'defect_code' => $defect->defect_code,
                    'reason' => $i === 0 ? '外观不良待评审' : '尺寸超差待 MRB 评审',
                    'location' => '隔离区 A-0'.($i + 1),
                    'status' => $i === 0 ? 'quarantined' : 'reviewing',
                    'created_by' => $qualityUser,
                    'quarantined_at' => now()->subDays(2 - $i)->setTime(14, 10),
                    'remark' => '岗位工作台演示隔离',
                ]
            );
        }

        $reviewQuarantine = $quarantines[1] ?? $quarantines[0] ?? null;
        if ($reviewQuarantine !== null) {
            MrbReview::query()->updateOrCreate(
                ['review_no' => 'MRB-DEMO-0001'],
                [
                    'quarantine_id' => $reviewQuarantine->id,
                    'chair_id' => $qualityUser,
                    'member_ids' => $memberIds,
                    'meeting_at' => now()->addDay()->setTime(10, 0),
                    'conclusion' => null,
                    'note' => '待质量、工艺、生产三方评审处置方式。',
                    'status' => 'draft',
                ]
            );
        }

        if (SpcAlarm::query()->where('status', 'open')->exists()) {
            return;
        }

        $inspections = Inspection::query()
            ->whereNotNull('template_id')
            ->orderByDesc('id')
            ->limit(3)
            ->get();
        foreach ($inspections as $i => $inspection) {
            SpcAlarm::query()->create([
                'inspection_id' => $inspection->id,
                'inspection_no' => $inspection->inspection_no,
                'template_id' => $inspection->template_id,
                'operation_id' => $inspection->operation_id,
                'item_name' => ['焊点高度', '装配扭矩', '外径尺寸'][$i % 3],
                'value' => [2.86, 1.72, 10.12][$i % 3],
                'lsl' => [2.90, 1.80, 9.90][$i % 3],
                'usl' => [3.20, 2.20, 10.10][$i % 3],
                'rule' => 'spec',
                'severity' => $i === 0 ? 'high' : 'medium',
                'message' => '检验值超出规格限，请确认过程参数与测量系统。',
                'status' => 'open',
            ]);
        }
    }
}
