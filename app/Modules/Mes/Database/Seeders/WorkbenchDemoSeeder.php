<?php

declare(strict_types=1);

namespace App\Modules\Mes\Database\Seeders;

use App\Modules\Mes\Models\AndonCall;
use App\Modules\Mes\Models\Equipment;
use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Models\ProductionReport;
use App\Modules\Mes\Models\Shift;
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
}
