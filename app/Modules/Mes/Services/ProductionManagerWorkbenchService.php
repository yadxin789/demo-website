<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\AndonCall;
use App\Modules\Mes\Models\Defect;
use App\Modules\Mes\Models\Ecn;
use App\Modules\Mes\Models\EquipmentRepair;
use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Models\ProductionReport;
use App\Modules\Mes\Models\WorkOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 生产经理工作台聚合（2026-12）。
 *
 * 设计口径：
 *   1. 先回答「今天必须处理什么」：交期风险工单、未关闭安灯、待生效 ECN；
 *   2. 再回答「结果怎么样」：已开工工单的计划达成率、一次合格率、异常闭环率；
 *   3. 最后回答「瓶颈在哪里」：14 天计划/实际、停机 Pareto、缺陷 Top5。
 *
 * 所有业务查询都走 OrgScope（内部包含 DataScope），
 * 既尊重账号数据边界，也尊重页面上的工厂/车间/产线视角。
 */
class ProductionManagerWorkbenchService
{
    private const TREND_DAYS = 14;

    /** 与 EquipmentRepair::REASONS 对齐，避免在视图里散落中文映射 */
    private const DOWNTIME_LABELS = [
        'MECH' => '机械故障',
        'ELEC' => '电气故障',
        'PNEU' => '气路 / 液压',
        'TOOL' => '刀具 / 模具',
        'MATERIAL' => '缺料待机',
        'CHANGE' => '换型调试',
        'PROGRAM' => '程序 / 参数',
        'OTHER' => '其他',
    ];

    private const DEFECT_LABELS = [
        'WELD-COLD' => '虚焊 / 冷焊',
        'SOLDER-BRIDGE' => '连锡短路',
        'COMP-SHIFT' => '元件偏移',
        'SCRATCH' => '外观划伤',
        'FUNC-FAIL' => '功能不通',
        'DF-SOLDER' => 'DF 焊接',
    ];

    public function __construct(private readonly OrgScope $org) {}

    /**
     * @return array{
     *   kpis: array<int, array<string, mixed>>,
     *   trend: array<string, mixed>,
     *   downtime: array<string, mixed>,
     *   defects: array<string, mixed>,
     *   actions: array<int, array<string, mixed>>,
     *   orders: array<int, array<string, mixed>>,
     *   asOf: string
     * }
     */
    public function build(): array
    {
        $today = now()->startOfDay();
        $start = $today->copy()->subDays(self::TREND_DAYS - 1);

        $orders = $this->orders();
        $reports = $this->reportRows($start, $today);
        $trend = $this->trend($orders, $reports, $start, $today);

        return [
            'kpis' => $this->kpis($orders, $trend, $start, $today),
            'trend' => $trend,
            'downtime' => $this->downtimePareto($start, $today),
            'defects' => $this->defectTop($start, $today),
            'actions' => $this->actions($orders),
            'orders' => $this->focusOrders($orders),
            'asOf' => now()->format('Y-m-d H:i'),
        ];
    }

    /** @return Collection<int, WorkOrder> */
    private function orders(): Collection
    {
        return $this->org->applyWorkOrders(WorkOrder::query())
            ->with('product:id,code,name')
            ->orderBy('plan_end')
            ->orderBy('priority', 'desc')
            ->get();
    }

    /** @return Collection<string, object> keyBy(Y-m-d) */
    private function reportRows(Carbon $start, Carbon $end): Collection
    {
        return ProductionReport::query()
            ->whereBetween('reported_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()])
            ->whereHas('workOrder', fn ($q) => $this->org->applyWorkOrders($q))
            ->selectRaw('DATE(reported_at) as d, SUM(ok_qty) as ok, SUM(defect_qty) as ng, SUM(minutes) as minutes')
            ->groupByRaw('DATE(reported_at)')
            ->orderBy('d')
            ->get()
            ->keyBy('d');
    }

    /**
     * 近 14 天计划 vs 实际。
     *
     * 计划口径：只把「已开工/已完工」的工单按计划开始-结束日均分摊，
     * 不把草稿/已下达未开工算进分母，避免生产经理看到一个永远完不成的计划。
     *
     * @param  Collection<int, WorkOrder>  $orders
     * @param  Collection<string, object>  $reports
     * @return array{labels: array<int, string>, plan: array<int, float>, actual: array<int, float>, plan14: float, actual14: float, attainment: float, spark: array<int, float>}
     */
    private function trend(Collection $orders, Collection $reports, Carbon $start, Carbon $today): array
    {
        $labels = [];
        $plan = [];
        $actual = [];
        $days = [];

        for ($cursor = $start->copy(); $cursor <= $today; $cursor->addDay()) {
            $key = $cursor->format('Y-m-d');
            $days[$key] = 0.0;
            $labels[] = $cursor->format('m-d');
            $actual[$key] = (float) ($reports[$key]->ok ?? 0);
        }

        foreach ($orders as $order) {
            if (! in_array($order->status, ['in_progress', 'completed'], true)) {
                continue;
            }
            if (! $order->plan_start || ! $order->plan_end) {
                continue;
            }

            $planStart = $order->plan_start->copy()->startOfDay();
            $planEnd = $order->plan_end->copy()->startOfDay();
            if ($planEnd->lt($planStart)) {
                $planEnd = $planStart->copy();
            }

            $totalDays = max(1, (int) $planStart->diffInDays($planEnd) + 1);
            $daily = (float) $order->plan_qty / $totalDays;

            $from = $planStart->lt($start) ? $start->copy() : $planStart->copy();
            $to = $planEnd->gt($today) ? $today->copy() : $planEnd->copy();

            for ($cursor = $from->copy(); $cursor <= $to; $cursor->addDay()) {
                $key = $cursor->format('Y-m-d');
                if (array_key_exists($key, $days)) {
                    $days[$key] += $daily;
                }
            }
        }

        foreach ($days as $key => $value) {
            $plan[] = round($value, 1);
        }

        $actualValues = array_map(fn (string $key) => round($actual[$key] ?? 0, 1), array_keys($days));
        $plan14 = array_sum($plan);
        $actual14 = array_sum($actualValues);
        $attainment = $plan14 > 0 ? $actual14 / $plan14 * 100 : 0.0;

        // KPI 迷你趋势：计划达成率的 7 天切片，末尾 7 个点与页面主图一致
        $spark = [];
        foreach (array_slice(array_keys($days), -7) as $key) {
            $p = (float) ($days[$key] ?? 0);
            $a = (float) ($actual[$key] ?? 0);
            $spark[] = $p > 0 ? round($a / $p * 100, 1) : 0.0;
        }

        return [
            'labels' => $labels,
            'plan' => $plan,
            'actual' => $actualValues,
            'plan14' => round($plan14, 1),
            'actual14' => round($actual14, 1),
            'attainment' => round($attainment, 1),
            'spark' => $spark,
        ];
    }

    /**
     * @param  Collection<int, WorkOrder>  $orders
     * @param  array<string, mixed>  $trend
     * @return array<int, array<string, mixed>>
     */
    private function kpis(Collection $orders, array $trend, Carbon $start, Carbon $today): array
    {
        $active = $orders->whereIn('status', ['released', 'in_progress']);
        $overdue = $active->filter(fn (WorkOrder $o) => $o->plan_end && $o->plan_end->lt($today))->count();
        $dueSoon = $active->filter(fn (WorkOrder $o) => $o->plan_end && $o->plan_end->gte($today) && $o->plan_end->lte($today->copy()->addDays(3)))->count();
        $risk = $overdue + $dueSoon;

        [$yield, $yieldTotal, $yieldPass, $yieldSpark] = $this->yieldKpi($start, $today, $trend);
        [$closure, $andonTotal, $andonResolved, $closureSpark] = $this->closureKpi($start, $today);

        return [
            [
                'key' => 'plan',
                'label' => '计划达成率',
                'value' => $this->num($trend['attainment'], 1),
                'unit' => '%',
                'meta' => '近14天实际 '.$this->num($trend['actual14']).' / 计划 '.$this->num($trend['plan14']),
                'target' => '目标 95%',
                'tone' => $trend['attainment'] >= 95 ? 'success' : ($trend['attainment'] >= 80 ? 'warning' : 'danger'),
                'icon' => 'fa-bullseye',
                'spark' => $trend['spark'],
                'route' => route('mes.reports.output'),
            ],
            [
                'key' => 'risk',
                'label' => '交期风险',
                'value' => (string) $risk,
                'unit' => '单',
                'meta' => '逾期 '.$overdue.' · 3 天内 '.$dueSoon,
                'target' => '目标 0 逾期',
                'tone' => $overdue > 0 ? 'danger' : ($risk > 0 ? 'warning' : 'success'),
                'icon' => 'fa-triangle-exclamation',
                'spark' => [],
                'route' => route('mes.work-orders.index'),
            ],
            [
                'key' => 'yield',
                'label' => '一次合格率',
                'value' => $this->num($yield, 1),
                'unit' => '%',
                'meta' => '近14天检验 '.$yieldPass.' 合格 / '.$yieldTotal.' 批',
                'target' => '目标 98%',
                'tone' => $yield >= 98 ? 'success' : ($yield >= 95 ? 'warning' : 'danger'),
                'icon' => 'fa-clipboard-check',
                'spark' => $yieldSpark,
                'route' => route('mes.quality.inspections.index'),
            ],
            [
                'key' => 'closure',
                'label' => '异常闭环率',
                'value' => $this->num($closure, 1),
                'unit' => '%',
                'meta' => '近14天新增 '.$andonTotal.' 起，已关闭 '.$andonResolved.' 起',
                'target' => '目标 90%',
                'tone' => $closure >= 90 ? 'success' : ($closure >= 70 ? 'warning' : 'danger'),
                'icon' => 'fa-tower-broadcast',
                'spark' => $closureSpark,
                'route' => route('mes.andon.index'),
            ],
        ];
    }

    /**
     * 一次合格率优先取检验判定；没有检验数据时回退到报工良率。
     *
     * @param  array<string, mixed>  $trend
     * @return array{0: float, 1: int, 2: int, 3: array<int, float>}
     */
    private function yieldKpi(Carbon $start, Carbon $today, array $trend): array
    {
        $rows = $this->org->applyInspections(Inspection::query())
            ->whereNotNull('result')
            ->whereBetween('inspected_at', [$start->copy()->startOfDay(), $today->copy()->endOfDay()])
            ->get(['result', 'inspected_at']);

        $pass = $rows->where('result', 'pass')->count();
        $fail = $rows->where('result', 'fail')->count();
        $total = $pass + $fail;

        if ($total === 0) {
            $actual = (float) $trend['actual14'];
            $ng = (float) ProductionReport::query()
                ->whereBetween('reported_at', [$start->copy()->startOfDay(), $today->copy()->endOfDay()])
                ->whereHas('workOrder', fn ($q) => $this->org->applyWorkOrders($q))
                ->sum('defect_qty');
            $yield = ($actual + $ng) > 0 ? $actual / ($actual + $ng) * 100 : 0.0;

            return [round($yield, 1), 0, 0, array_fill(0, 7, round($yield, 1))];
        }

        $spark = [];
        for ($cursor = $today->copy()->subDays(6); $cursor <= $today; $cursor->addDay()) {
            $windowStart = $cursor->copy()->subDays(6)->startOfDay();
            $windowEnd = $cursor->copy()->endOfDay();
            $window = $rows->filter(fn (Inspection $row) => $row->inspected_at
                && $row->inspected_at->gte($windowStart)
                && $row->inspected_at->lte($windowEnd));
            $p = $window->where('result', 'pass')->count();
            $f = $window->where('result', 'fail')->count();
            $spark[] = ($p + $f) > 0 ? round($p / ($p + $f) * 100, 1) : 0.0;
        }

        return [round($pass / $total * 100, 1), $total, $pass, $spark];
    }

    /**
     * @return array{0: float, 1: int, 2: int, 3: array<int, float>}
     */
    private function closureKpi(Carbon $start, Carbon $today): array
    {
        $calls = $this->andonQuery()
            ->whereBetween('called_at', [$start->copy()->startOfDay(), $today->copy()->endOfDay()])
            ->get(['status', 'called_at']);

        $total = $calls->count();
        $resolved = $calls->where('status', 'resolved')->count();
        $rate = $total > 0 ? $resolved / $total * 100 : 0.0;

        $spark = [];
        for ($cursor = $today->copy()->subDays(6); $cursor <= $today; $cursor->addDay()) {
            $windowStart = $cursor->copy()->subDays(6)->startOfDay();
            $windowEnd = $cursor->copy()->endOfDay();
            $window = $calls->filter(fn (AndonCall $call) => $call->called_at
                && $call->called_at->gte($windowStart)
                && $call->called_at->lte($windowEnd));
            $windowTotal = $window->count();
            $windowResolved = $window->where('status', 'resolved')->count();
            $spark[] = $windowTotal > 0 ? round($windowResolved / $windowTotal * 100, 1) : 0.0;
        }

        return [round($rate, 1), $total, $resolved, $spark];
    }

    /**
     * 停机原因 Pareto（近 14 天），不足 5 类时按实际类别展示。
     *
     * @return array{labels: array<int, string>, values: array<int, float>, cumulative: array<int, float>, total: float, top3: float}
     */
    private function downtimePareto(Carbon $start, Carbon $today): array
    {
        $rows = EquipmentRepair::query()
            ->whereNotNull('downtime_reason')
            ->where('down_minutes', '>', 0)
            ->whereBetween('created_at', [$start->copy()->startOfDay(), $today->copy()->endOfDay()])
            ->whereHas('equipment', fn ($q) => $this->org->applyEquipments($q))
            ->selectRaw('downtime_reason, SUM(down_minutes) as mins')
            ->groupBy('downtime_reason')
            ->orderByDesc('mins')
            ->get();

        $labels = [];
        $values = [];
        $total = 0.0;
        foreach ($rows as $row) {
            $minutes = (float) $row->mins;
            if ($minutes <= 0) {
                continue;
            }
            $labels[] = self::DOWNTIME_LABELS[$row->downtime_reason] ?? '未分类';
            $values[] = round($minutes, 0);
            $total += $minutes;
        }

        $cumulative = [];
        $running = 0.0;
        $top3 = 0.0;
        foreach ($values as $i => $value) {
            $running += $value;
            $cumulative[] = $total > 0 ? round($running / $total * 100, 1) : 0.0;
            if ($i < 3) {
                $top3 += $value;
            }
        }

        return [
            'labels' => $labels,
            'values' => $values,
            'cumulative' => $cumulative,
            'total' => round($total, 0),
            'top3' => $total > 0 ? round($top3 / $total * 100, 1) : 0.0,
        ];
    }

    /**
     * 缺陷 Top5（近 14 天），按数量降序。
     *
     * @return array{labels: array<int, string>, values: array<int, float>, total: float, topShare: float}
     */
    private function defectTop(Carbon $start, Carbon $today): array
    {
        $base = Defect::query()
            ->whereBetween('created_at', [$start->copy()->startOfDay(), $today->copy()->endOfDay()])
            ->whereHas('workOrder', fn ($q) => $this->org->applyWorkOrders($q));

        $total = (float) (clone $base)->sum('qty');
        $rows = $base
            ->selectRaw('defect_code, SUM(qty) as qty')
            ->groupBy('defect_code')
            ->orderByDesc('qty')
            ->limit(5)
            ->get();

        $labels = [];
        $values = [];
        foreach ($rows as $row) {
            $labels[] = self::DEFECT_LABELS[$row->defect_code] ?? $row->defect_code;
            $values[] = round((float) $row->qty, 1);
        }

        $top = array_sum($values);

        return [
            'labels' => $labels,
            'values' => $values,
            'total' => round($total, 1),
            'topShare' => $total > 0 ? round($top / $total * 100, 1) : 0.0,
        ];
    }

    /**
     * 今日行动队列：安灯优先，其次逾期/临期工单，最后待生效 ECN。
     *
     * @param  Collection<int, WorkOrder>  $orders
     * @return array<int, array<string, mixed>>
     */
    private function actions(Collection $orders): array
    {
        $items = [];
        $today = now()->startOfDay();

        $calls = $this->andonQuery()
            ->whereIn('status', ['open', 'acknowledged'])
            ->orderByRaw("case severity when 'critical' then 0 when 'high' then 1 when 'medium' then 2 else 3 end")
            ->orderBy('called_at')
            ->limit(3)
            ->get();

        foreach ($calls as $call) {
            $items[] = [
                'kind' => 'andon',
                'badge' => '安灯',
                'title' => $call->call_no.' · '.$call->title,
                'meta' => $call->severityLabel().' · 已等待 '.$this->duration($call->waitedMinutes()),
                'tone' => $call->severity === 'critical' ? 'danger' : ($call->severity === 'high' ? 'warning' : 'info'),
                'url' => route('mes.andon.index'),
                'priority' => $call->severity === 'critical' ? 0 : 1,
            ];
        }

        $riskOrders = $orders
            ->whereIn('status', ['released', 'in_progress'])
            ->filter(fn (WorkOrder $o) => $o->plan_end && $o->plan_end->lte($today->copy()->addDays(3)))
            ->sortBy(fn (WorkOrder $o) => $o->plan_end?->timestamp ?? PHP_INT_MAX)
            ->take(4);

        foreach ($riskOrders as $order) {
            $overdue = $order->plan_end && $order->plan_end->lt($today);
            $items[] = [
                'kind' => 'order',
                'badge' => $overdue ? '逾期工单' : '临期工单',
                'title' => $order->order_no.' · '.($order->product?->name ?? '—'),
                'meta' => '交期 '.$order->plan_end?->format('m-d').' · 完成 '.$this->num((float) $order->done_qty).' / '.$this->num((float) $order->plan_qty),
                'tone' => $overdue ? 'danger' : 'warning',
                'url' => route('mes.work-orders.show', $order),
                'priority' => $overdue ? 2 : 3,
            ];
        }

        $ecns = Ecn::query()
            ->whereIn('status', ['draft', 'reviewing'])
            ->orderBy('effective_at')
            ->limit(2)
            ->get(['id', 'ecn_no', 'title', 'status', 'effective_at']);

        foreach ($ecns as $ecn) {
            $items[] = [
                'kind' => 'ecn',
                'badge' => 'ECN',
                'title' => $ecn->ecn_no.' · '.$ecn->title,
                'meta' => $ecn->status === 'draft' ? '草稿待提交' : '评审中，待生效 '.($ecn->effective_at?->format('m-d') ?? '—'),
                'tone' => 'info',
                'url' => route('mes.master.ecns.index'),
                'priority' => 4,
            ];
        }

        usort($items, static fn (array $a, array $b) => [$a['priority'], $a['title']] <=> [$b['priority'], $b['title']]);

        return array_slice($items, 0, 6);
    }

    /**
     * 重点工单：未完工、交期最近的 8 张，附带风险标签。
     *
     * @param  Collection<int, WorkOrder>  $orders
     * @return array<int, array<string, mixed>>
     */
    private function focusOrders(Collection $orders): array
    {
        $today = now()->startOfDay();

        return $orders
            ->whereIn('status', ['released', 'in_progress'])
            ->sortBy(fn (WorkOrder $o) => $o->plan_end?->timestamp ?? PHP_INT_MAX)
            ->take(8)
            ->map(function (WorkOrder $order) use ($today): array {
                $plan = (float) $order->plan_qty;
                $done = (float) $order->done_qty;
                $progress = $plan > 0 ? (int) min(100, round($done / $plan * 100)) : 0;
                $overdue = $order->plan_end && $order->plan_end->lt($today);
                $dueSoon = $order->plan_end && $order->plan_end->gte($today) && $order->plan_end->lte($today->copy()->addDays(3));

                return [
                    'order_no' => $order->order_no,
                    'product' => $order->product?->name ?? '—',
                    'status' => $order->status,
                    'status_label' => match ($order->status) {
                        'released' => '已下达',
                        'in_progress' => '生产中',
                        default => $order->status,
                    },
                    'plan_qty' => $this->num($plan),
                    'done_qty' => $this->num($done),
                    'progress' => $progress,
                    'plan_end' => $order->plan_end?->format('m-d') ?? '—',
                    'risk' => $overdue ? '已逾期' : ($dueSoon ? '3 天内到期' : '正常'),
                    'risk_tone' => $overdue ? 'danger' : ($dueSoon ? 'warning' : 'success'),
                    'url' => route('mes.work-orders.show', $order),
                ];
            })
            ->values()
            ->all();
    }

    private function andonQuery()
    {
        $query = AndonCall::query();

        if (! $this->org->hasScope()) {
            return $query;
        }

        return $query->where(function ($q) {
            $q->whereHas('workOrder', fn ($w) => $this->org->applyWorkOrders($w))
                ->orWhereHas('equipment', fn ($e) => $this->org->applyEquipments($e));
        });
    }

    private function num(float $value, int $decimals = 0): string
    {
        $formatted = number_format($value, $decimals, '.', ',');

        return $decimals > 0
            ? rtrim(rtrim($formatted, '0'), '.')
            : $formatted;
    }

    private function duration(int $minutes): string
    {
        if ($minutes < 60) {
            return $minutes.' 分钟';
        }

        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return $rest > 0 ? $hours.' 小时 '.$rest.' 分' : $hours.' 小时';
    }
}
