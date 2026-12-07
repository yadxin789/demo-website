<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\AndonCall;
use App\Modules\Mes\Models\Defect;
use App\Modules\Mes\Models\DocumentSignature;
use App\Modules\Mes\Models\DocumentVersion;
use App\Modules\Mes\Models\Ecn;
use App\Modules\Mes\Models\Equipment;
use App\Modules\Mes\Models\EquipmentRepair;
use App\Modules\Mes\Models\FinishedReceipt;
use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Models\MaintenanceOrder;
use App\Modules\Mes\Models\MaintenancePlan;
use App\Modules\Mes\Models\Material;
use App\Modules\Mes\Models\MaterialIssue;
use App\Modules\Mes\Models\MrbReview;
use App\Modules\Mes\Models\ProductionReport;
use App\Modules\Mes\Models\Quarantine;
use App\Modules\Mes\Models\ShiftHandover;
use App\Modules\Mes\Models\SpcAlarm;
use App\Modules\Mes\Models\Tooling;
use App\Modules\Mes\Models\WorkOrder;
use App\Modules\Mes\Models\WorkOrderOperation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * 非生产经理岗位工作台的决策视图数据（2026-12）。
 *
 * 生产经理工作台（pm）已有独立服务；这里只服务其余 11 个岗位。
 * 统一输出：页头文案、近 14 天趋势、结构条、今日行动、说明，
 * 页面仍复用 WorkbenchController 已算好的四张 KPI 卡和工单列表。
 */
class RoleWorkbenchInsightsService
{
    private const TREND_DAYS = 14;

    private const WO_STATUS = [
        'draft' => '草稿',
        'released' => '已下达',
        'in_progress' => '生产中',
        'completed' => '已完工',
        'closed' => '已关闭',
        'cancelled' => '已取消',
    ];

    private const OP_STATUS = [
        'pending' => '待派工',
        'dispatched' => '已派工',
        'in_progress' => '加工中',
        'done' => '已完工',
    ];

    private const ECN_STATUS = [
        'draft' => '草稿',
        'reviewing' => '评审中',
        'approved' => '已审批',
        'applied' => '已生效',
        'rejected' => '已驳回',
    ];

    private const DOC_STATUS = [
        'draft' => '草稿',
        'pending' => '待审批',
        'effective' => '生效',
        'rejected' => '已驳回',
        'obsolete' => '已作废',
    ];

    private const EQ_STATUS = [
        'running' => '运行',
        'idle' => '待机',
        'repairing' => '维修中',
        'scrapped' => '已报废',
    ];

    private const MRO_STATUS = [
        'pending' => '待接单',
        'in_progress' => '维修中',
        'done' => '已完成',
    ];

    private const QUARANTINE_STATUS = [
        'quarantined' => '隔离中',
        'reviewing' => '评审中',
        'released' => '已放行',
        'rework' => '返工',
        'concession' => '让步接收',
        'scrap' => '报废',
    ];

    public function __construct(private readonly OrgScope $org) {}

    /** @return array<string, mixed> */
    public function build(string $workspace): array
    {
        $start = now()->startOfDay()->subDays(self::TREND_DAYS - 1);

        $payload = match ($workspace) {
            'plan' => $this->plan($start),
            'material' => $this->material($start),
            'leader' => $this->leader($start),
            'warehouse' => $this->warehouse($start),
            'engineering' => $this->engineering($start),
            'equipment' => $this->equipment($start),
            'maintenance' => $this->maintenance($start),
            'quality' => $this->quality($start),
            'inspection' => $this->inspection($start),
            'document' => $this->document($start),
            'calibration' => $this->calibration($start),
            default => $this->fallback(),
        };

        $payload['table'] = $this->tableFor($workspace);

        return $payload + ['asOf' => now()->format('Y-m-d H:i')];
    }

    /** @return array<string, mixed> */
    private function plan(Carbon $start): array
    {
        $orders = $this->org->applyWorkOrders(WorkOrder::query())->get();
        $draft = $orders->where('status', 'draft')->count();
        $released = $orders->where('status', 'released')->count();
        $active = $orders->whereIn('status', ['released', 'in_progress']);
        $dueRisk = $active->filter(fn (WorkOrder $o) => $o->plan_end !== null
            && $o->plan_end->lte(now()->addDays(3)))->count();
        $overdue = $active->filter(fn (WorkOrder $o) => $o->plan_end !== null
            && $o->plan_end->lt(now()->startOfDay()))->count();
        $unplanned = $this->org->applyWorkOrders(WorkOrder::query())
            ->whereIn('status', ['released', 'in_progress'])
            ->whereNotExists(function ($q): void {
                $q->selectRaw('1')->from('aps_schedules')
                    ->whereColumn('aps_schedules.work_order_id', 'work_orders.id');
            })->count();

        $trendStart = now()->startOfDay();
        $trendEnd = $trendStart->copy()->addDays(self::TREND_DAYS - 1);
        $plannedEnds = $this->countSeries(
            WorkOrder::class,
            'plan_end',
            $trendStart,
            fn (Builder $q) => $this->org->applyWorkOrders($q),
            $trendEnd
        );
        $trend = $this->trend($this->dayLabels($trendStart), [
            $this->series('计划完工', $plannedEnds, 'bar', '#2563eb'),
        ], '单', '峰值 '.max($plannedEnds ?: [0]).' 单/日');

        return [
            'meta' => $this->meta(
                '计划员 · 排产视图',
                '先保交期，再平衡产能',
                '看未来 14 天计划完工负荷；右侧先处理未下达、未排产和临期工单。',
                '未来 14 天计划完工负荷',
                '按工单计划完工日统计，提前识别交付拥堵。',
                '工单状态结构',
                '当前数据范围内的工单分布，帮助判断在手排产压力。',
                '按「能不能开工」和「会不会误期」排序。',
                ['草稿工单先确认物料与工艺，再下达。', '已下达未排产要优先补齐 APS 记录。', '交期风险按 3 天内到期统计，逾期单独提示。']
            ),
            'trend' => $trend,
            'breakdown' => $this->packBreakdown(
                $this->statusItems($orders->groupBy('status')->map->count()->all(), self::WO_STATUS, [
                    'draft' => 'secondary', 'released' => 'primary', 'in_progress' => 'info',
                    'completed' => 'success', 'closed' => 'secondary', 'cancelled' => 'danger',
                ]),
                '单',
                '结构用于判断当前是「缺计划」还是「缺执行」。'
            ),
            'actions' => $this->pickActions([
                $draft > 0 ? $this->act('先处理草稿工单', "{$draft} 张工单仍在草稿，尚未进入排产", 'warning', 'fa-file-pen', 'mes.work-orders.index', [], "{$draft} 单") : null,
                $unplanned > 0 ? $this->act('补齐 APS 排产记录', "{$unplanned} 张已下达/生产中工单没有排产记录", 'danger', 'fa-calendar-plus', 'mes.aps.index', [], "{$unplanned} 单") : null,
                $dueRisk > 0 ? $this->act('盯住临期工单', "{$dueRisk} 张工单 3 天内到期，其中 {$overdue} 张已逾期", 'danger', 'fa-triangle-exclamation', 'mes.work-orders.index', [], "{$dueRisk} 单") : null,
                $released > 0 ? $this->act('推动已下达工单开工', "{$released} 张工单已下达但尚未开工", 'primary', 'fa-play', 'mes.work-orders.index', [], "{$released} 单") : null,
                $this->act('查看排产总览', '检查工作中心负荷与排产序列', 'info', 'fa-calendar-days', 'mes.aps.index'),
            ]),
            'table_title' => '重点工单',
        ];
    }

    /** @return array<string, mixed> */
    private function material(Carbon $start): array
    {
        $pending = MaterialIssue::query()->whereIn('status', ['draft', 'partial'])->count();
        $issued = MaterialIssue::query()->where('status', 'issued')->count();
        $shortages = Material::query()
            ->whereColumn('stock_qty', '<', 'safety_stock')
            ->orderByRaw('(safety_stock - stock_qty) DESC')
            ->limit(5)
            ->get();
        $hasShortage = $shortages->isNotEmpty();

        $trend = $this->trend($this->dayLabels($start), [
            $this->series('领料单', $this->countSeries(MaterialIssue::class, 'created_at', $start), 'bar', '#2563eb'),
            $this->series('已发料', $this->countSeries(
                MaterialIssue::class,
                'issued_at',
                $start,
                fn (Builder $q) => $q->where('status', 'issued')
            ), 'line', '#16a34a'),
        ], '单', '峰值 '.$this->dailyPeak($start, MaterialIssue::class, 'created_at').' 单/日');

        if ($hasShortage) {
            $items = $shortages->map(function (Material $m): array {
                $shortage = max(0, (float) $m->safety_stock - (float) $m->stock_qty);

                return [
                    'label' => $m->name,
                    'value' => round($shortage, 1),
                    'hint' => '安全 '.$this->qty($m->safety_stock).' / 现有 '.$this->qty($m->stock_qty).' '.$m->unit,
                    'tone' => 'danger',
                ];
            })->all();
            $breakdownUnit = '件';
            $breakdownTitle = '安全库存缺口 Top5';
            $breakdownSub = '缺口 = 安全库存 − 现有库存，仅显示缺口最大的物料。';
            $breakdownNote = '缺口为 0 的物料不会进入此图。';
        } else {
            // 演示数据库存充足时，不让结构图空着；改为看库存金额的品类结构。
            $categoryRows = Material::query()
                ->selectRaw('category, count(*) as c, sum(stock_qty * std_cost) as amount')
                ->groupBy('category')
                ->get()
                ->keyBy('category');
            $items = [];
            foreach (['finished' => '成品', 'raw' => '原材料', 'semi' => '半成品'] as $key => $label) {
                $row = $categoryRows->get($key);
                $items[] = [
                    'label' => $label,
                    'value' => round((float) ($row->amount ?? 0), 0),
                    'hint' => (int) ($row->c ?? 0).' 个品类',
                    'tone' => $key === 'raw' ? 'primary' : ($key === 'semi' ? 'warning' : 'success'),
                ];
            }
            $breakdownUnit = '元';
            $breakdownTitle = '库存金额结构';
            $breakdownSub = '当前没有安全库存缺口，改看成品/原材料/半成品的库存金额占用。';
            $breakdownNote = '金额 = 现有库存 × 标准成本，仅用于结构判断。';
        }

        return [
            'meta' => $this->meta(
                '物控员 · 齐套视图',
                '先保齐套，再压库存',
                '左侧看领料节奏和库存结构；右侧优先处理待发料、安全库存缺口和隔离物料。',
                '近 14 天领料 vs 发料',
                '领料单按创建日统计，已发料按实际发料日统计。',
                $breakdownTitle,
                $breakdownSub,
                '按缺料影响面排序，优先处理停线风险。',
                ['待发料里先看 partial，通常已经有部分物料到线。', '缺口物料要和采购在途、替代料一起判断。', '隔离物料未放行前不能默认可用。']
            ),
            'trend' => $trend,
            'breakdown' => $this->packBreakdown($items, $breakdownUnit, $breakdownNote),
            'actions' => $this->pickActions([
                $pending > 0 ? $this->act('处理待发料单', "{$pending} 张领料单待发或部分发料", 'warning', 'fa-boxes-packing', 'mes.issues.index', [], "{$pending} 单") : null,
                $hasShortage ? $this->act('追缺料与替代料', "{$shortages->count()} 个物料低于安全库存，最高缺口 ".$this->qty($shortages->first()->safety_stock - $shortages->first()->stock_qty), 'danger', 'fa-arrow-trend-down', 'mes.master.materials.index', [], "{$shortages->count()} 项") : null,
                ! $hasShortage ? $this->act('压降低效库存', '当前无安全库存缺口，按库存金额排查高占用物料', 'info', 'fa-arrow-trend-down', 'mes.master.materials.index') : null,
                $this->act('核对隔离物料', '隔离库存未放行前不参与齐套', 'danger', 'fa-ban', 'mes.quality.quarantines.index'),
                $this->act('查看待检批次', '检验未放行会影响物料可用性', 'info', 'fa-clipboard-check', 'mes.quality.inspections.index'),
                $issued > 0 ? $this->act('复盘已发料', "{$issued} 张领料单已完成发料", 'success', 'fa-check', 'mes.issues.index', [], "{$issued} 单") : null,
            ]),
            'table_title' => '重点工单',
        ];
    }

    /** @return array<string, mixed> */
    private function leader(Carbon $start): array
    {
        $ops = WorkOrderOperation::query()
            ->whereHas('workOrder', fn (Builder $q) => $this->org->applyWorkOrders($q));
        $opCounts = (clone $ops)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status')->all();
        $pendingOps = (int) ($opCounts['pending'] ?? 0);
        $unassigned = (clone $ops)->whereIn('status', ['pending', 'dispatched'])
            ->whereNull('assignee_id')->count();
        $openAndon = AndonCall::query()->whereIn('status', ['open', 'acknowledged'])->count();
        $pendingHandover = ShiftHandover::query()->where('status', 'pending')->count();

        $trend = $this->trend($this->dayLabels($start), [
            $this->series('报工笔数', $this->countSeries(
                ProductionReport::class,
                'reported_at',
                $start,
                fn (Builder $q) => $q->whereHas('workOrder', fn (Builder $w) => $this->org->applyWorkOrders($w))
            ), 'bar', '#2563eb'),
            $this->series('完工工序', $this->countSeries(
                WorkOrderOperation::class,
                'finished_at',
                $start,
                fn (Builder $q) => $q->where('status', 'done')
                    ->whereHas('workOrder', fn (Builder $w) => $this->org->applyWorkOrders($w))
            ), 'line', '#16a34a'),
        ], '笔', '峰值 '.$this->dailyPeak($start, ProductionReport::class, 'reported_at').' 笔/日');

        return [
            'meta' => $this->meta(
                '班组长 · 现场视图',
                '先派工，再盯异常',
                '左侧看现场报工与完工节奏；右侧先处理待派工序、安灯和交接。',
                '近 14 天报工 vs 完工',
                '报工按报工时间统计，完工工序按 actual 完工时间统计。',
                '工序状态结构',
                '待派 + 已派 + 加工中 + 已完工，定位现场拥堵点。',
                '按「会不会停线」排序，最多显示 6 条。',
                ['待派工序先确认技能匹配，再派给个人。', '安灯未关闭会持续占用现场管理注意力。', '交接未确认会把问题带到下一班。']
            ),
            'trend' => $trend,
            'breakdown' => $this->packBreakdown(
                $this->statusItems($opCounts, self::OP_STATUS, [
                    'pending' => 'danger', 'dispatched' => 'warning',
                    'in_progress' => 'primary', 'done' => 'success',
                ]),
                '道',
                '工序结构反映当前现场是在等派工、等加工还是等完工确认。'
            ),
            'actions' => $this->pickActions([
                $pendingOps > 0 ? $this->act('先派待派工序', "{$pendingOps} 道工序还在待派，{$unassigned} 道未指定人员", 'danger', 'fa-diagram-project', 'mes.work-orders.index', [], "{$pendingOps} 道") : null,
                $openAndon > 0 ? $this->act('关闭现场安灯', "{$openAndon} 起安灯未关闭", 'danger', 'fa-tower-broadcast', 'mes.andon.index', [], "{$openAndon} 起") : null,
                $pendingHandover > 0 ? $this->act('确认班次交接', "{$pendingHandover} 条交接待确认", 'warning', 'fa-arrows-rotate', 'mes.shifts.handovers.index', [], "{$pendingHandover} 条") : null,
                $this->act('查看在制工单', '检查在制工单的工序进度与瓶颈', 'primary', 'fa-industry', 'mes.work-orders.index'),
                $this->act('查看技能矩阵', '派工前核对技能与持证状态', 'info', 'fa-user-check', 'mes.master.skills.index'),
            ]),
            'table_title' => '重点工单',
        ];
    }

    /** @return array<string, mixed> */
    private function warehouse(Carbon $start): array
    {
        $todayReceipts = FinishedReceipt::query()->where('received_at', '>=', now()->startOfDay())->count();
        $pendingIssues = MaterialIssue::query()->whereIn('status', ['draft', 'partial'])->count();
        $pendingInspections = $this->org->applyInspections(Inspection::query())->whereNull('result')->count();
        $quarantine = Quarantine::query()->where('status', 'quarantined')->count();

        $trend = $this->trend($this->dayLabels($start), [
            $this->series('成品入库', $this->countSeries(FinishedReceipt::class, 'received_at', $start), 'bar', '#2563eb'),
            $this->series('领料出库', $this->countSeries(
                MaterialIssue::class,
                'issued_at',
                $start,
                fn (Builder $q) => $q->where('status', 'issued')
            ), 'line', '#f59e0b'),
        ], '单', '峰值 '.$this->dailyPeak($start, FinishedReceipt::class, 'received_at').' 单/日');

        $categoryCounts = Material::query()
            ->selectRaw('category, count(*) as c')
            ->groupBy('category')
            ->pluck('c', 'category')
            ->all();
        $categoryLabels = ['finished' => '成品', 'raw' => '原材料', 'semi' => '半成品'];
        $items = [];
        foreach ($categoryLabels as $key => $label) {
            $items[] = [
                'label' => $label,
                'value' => (int) ($categoryCounts[$key] ?? 0),
                'hint' => '物料品类数',
                'tone' => $key === 'raw' ? 'primary' : ($key === 'semi' ? 'warning' : 'success'),
            ];
        }

        return [
            'meta' => $this->meta(
                '仓管员 · 收发存视图',
                '先收得进，再发得出',
                '左侧看成品入库与领料出库节奏；右侧先处理入库、待发料和待检/隔离。',
                '近 14 天入库 vs 出库',
                '成品入库按收货时间统计，领料出库按实际发料时间统计。',
                '库存品类结构',
                '按物料主数据的成品/原材料/半成品分类统计品类数。',
                '按「今日必须动」排序。',
                ['今日入库为 0 时先确认成品是否已完工待收。', '待发料单要和线边库存一起核对，避免重复发料。', '待检与隔离物料要物理分区，不能混放。']
            ),
            'trend' => $trend,
            'breakdown' => $this->packBreakdown($items, '种', '品类结构用于判断仓库作业重心。'),
            'actions' => $this->pickActions([
                $todayReceipts > 0 ? $this->act('完成今日成品入库', "{$todayReceipts} 张收货单待处理", 'primary', 'fa-arrow-down-to-square', 'mes.receipts.index', [], "{$todayReceipts} 单") : null,
                $pendingIssues > 0 ? $this->act('处理待发料', "{$pendingIssues} 张领料单待发或部分发料", 'warning', 'fa-boxes-packing', 'mes.issues.index', [], "{$pendingIssues} 单") : null,
                $pendingInspections > 0 ? $this->act('送检待检批次', "{$pendingInspections} 个批次待检验", 'info', 'fa-clipboard-check', 'mes.quality.inspections.index', [], "{$pendingInspections} 批") : null,
                $quarantine > 0 ? $this->act('隔离区盘点', "{$quarantine} 个批次仍在隔离", 'danger', 'fa-ban', 'mes.quality.quarantines.index', [], "{$quarantine} 批") : null,
                $this->act('查看库存台账', '核对物料现存、安全库存与批次', 'primary', 'fa-warehouse', 'mes.master.materials.index'),
                $this->act('查看成品库存', '核对已入库成品与库位', 'info', 'fa-boxes-stacked', 'mes.receipts.index'),
            ]),
            'table_title' => '重点工单',
        ];
    }

    /** @return array<string, mixed> */
    private function engineering(Carbon $start): array
    {
        $ecnCounts = Ecn::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status')->all();
        $draftEcn = (int) ($ecnCounts['draft'] ?? 0);
        $reviewingEcn = (int) ($ecnCounts['reviewing'] ?? 0);
        $pendingDocs = DocumentVersion::query()->where('status', 'pending')->count();
        $bomCount = \App\Modules\Mes\Models\Bom::query()->count();

        $trend = $this->trend($this->dayLabels($start), [
            $this->series('ECN 新增', $this->countSeries(Ecn::class, 'created_at', $start), 'bar', '#7c3aed'),
            $this->series('文档提交', $this->countSeries(
                DocumentVersion::class,
                'submitted_at',
                $start,
                fn (Builder $q) => $q->whereNotNull('submitted_at')
            ), 'line', '#f59e0b'),
        ], '单', '峰值 '.$this->dailyPeak($start, Ecn::class, 'created_at').' 单/日');

        return [
            'meta' => $this->meta(
                '工艺工程师 · 变更视图',
                '先评变更，再放文档',
                '左侧看 ECN 与受控文档节奏；右侧先处理草稿、评审中和待发布文档。',
                '近 14 天 ECN vs 文档提交',
                'ECN 按创建日统计，文档按提交审批时间统计。',
                'ECN 状态结构',
                '草稿、评审中、已生效、已驳回的变更单分布。',
                '按变更影响面排序。',
                ['草稿 ECN 先补齐影响分析与验证方案。', '评审中 ECN 要确认 BOM/工艺联动的版本号。', '文档未发布前，现场仍按旧版执行。']
            ),
            'trend' => $trend,
            'breakdown' => $this->packBreakdown(
                $this->statusItems($ecnCounts, self::ECN_STATUS, [
                    'draft' => 'secondary', 'reviewing' => 'warning',
                    'applied' => 'success', 'rejected' => 'danger',
                ]),
                '单',
                'ECN 结构反映变更管理的积压位置。'
            ),
            'actions' => $this->pickActions([
                $draftEcn > 0 ? $this->act('完善草稿 ECN', "{$draftEcn} 张 ECN 仍在草稿", 'warning', 'fa-file-circle-plus', 'mes.master.ecns.index', [], "{$draftEcn} 单") : null,
                $reviewingEcn > 0 ? $this->act('推进 ECN 评审', "{$reviewingEcn} 张 ECN 评审中", 'primary', 'fa-code-branch', 'mes.master.ecns.index', [], "{$reviewingEcn} 单") : null,
                $pendingDocs > 0 ? $this->act('发布受控文档', "{$pendingDocs} 份文档待审批发布", 'warning', 'fa-file-shield', 'mes.documents.index', [], "{$pendingDocs} 份") : null,
                $this->act('核对 BOM 版本', "当前 {$bomCount} 个 BOM，检查与 ECN 生效版本是否一致", 'info', 'fa-layer-group', 'mes.master.boms.index', [], "{$bomCount} 个"),
                $this->act('查看变更历史', '按产品追溯 ECN 与版本变更', 'secondary', 'fa-clock-rotate-left', 'mes.master.ecns.index'),
            ]),
            'table_title' => '关联工单',
        ];
    }

    /** @return array<string, mixed> */
    private function equipment(Carbon $start): array
    {
        $equipment = $this->org->applyEquipments(Equipment::query())->get();
        $abnormal = $equipment->whereIn('status', ['repairing', 'scrapped'])->count();
        $repairing = MaintenanceOrder::query()->where('status', 'in_progress')->count();
        $pendingPm = MaintenanceOrder::query()->where('status', 'pending')->count();

        $repairScope = fn (Builder $q) => $q->whereHas('equipment', fn (Builder $e) => $this->org->applyEquipments($e));
        $trend = $this->trend($this->dayLabels($start), [
            $this->series('停机分钟', $this->sumSeries(
                EquipmentRepair::class,
                'created_at',
                'down_minutes',
                $start,
                $repairScope
            ), 'bar', '#ef4444'),
        ], '分钟', '峰值 '.$this->dailyPeak($start, EquipmentRepair::class, 'created_at', $repairScope).' 分钟/日');

        $reasonRows = EquipmentRepair::query()
            ->whereHas('equipment', fn (Builder $e) => $this->org->applyEquipments($e))
            ->whereBetween('created_at', [$start->copy()->startOfDay(), now()->endOfDay()])
            ->whereNotNull('downtime_reason')
            ->selectRaw('downtime_reason, sum(down_minutes) as m, count(*) as c')
            ->groupBy('downtime_reason')
            ->orderByDesc('m')
            ->limit(5)
            ->get();
        $items = $reasonRows->map(fn ($r): array => [
            'label' => EquipmentRepair::REASONS[$r->downtime_reason] ?? '未分类',
            'value' => (int) $r->m,
            'hint' => (int) $r->c.' 起停机',
            'tone' => 'danger',
        ])->all();

        return [
            'meta' => $this->meta(
                '设备工程师 · 可靠性视图',
                '先复活设备，再减少复发',
                '左侧看近 14 天停机分钟与原因结构；右侧先处理维修中、待接单和异常设备。',
                '近 14 天停机分钟',
                '按设备维修记录创建日汇总停机分钟。',
                '停机原因 Top5',
                '按原因汇总停机分钟，定位最该做根因分析的设备问题。',
                '按停机损失排序。',
                ['维修中设备优先确认备件与恢复时间。', '同一原因重复出现时，检查是否只做了恢复没做根因。', '待接单保养逾期会转化为突发停机。']
            ),
            'trend' => $trend,
            'breakdown' => $this->packBreakdown($items, '分钟', '只统计有停机原因的维修记录。'),
            'actions' => $this->pickActions([
                $abnormal > 0 ? $this->act('处理异常设备', "{$abnormal} 台设备维修中或已报废", 'danger', 'fa-triangle-exclamation', 'mes.equipment.index', [], "{$abnormal} 台") : null,
                $repairing > 0 ? $this->act('跟进维修中工单', "{$repairing} 张维修工单进行中", 'warning', 'fa-wrench', 'mes.maintenance.orders', [], "{$repairing} 张") : null,
                $pendingPm > 0 ? $this->act('安排待接单保养', "{$pendingPm} 张保养工单待接单", 'primary', 'fa-calendar-check', 'mes.maintenance.orders', [], "{$pendingPm} 张") : null,
                $this->act('查看设备健康', '结合预测性维护和可靠性分析安排检修', 'info', 'fa-heart-pulse', 'mes.equipment.predictive'),
                $this->act('查看可靠性分析', '复盘 MTBF / MTTR 与重复故障', 'secondary', 'fa-chart-line', 'mes.equipment.reliability'),
            ]),
            'table_title' => '关联工单',
        ];
    }

    /** @return array<string, mixed> */
    private function maintenance(Carbon $start): array
    {
        $orders = MaintenanceOrder::query()->get();
        $counts = $orders->groupBy('status')->map->count()->all();
        $pending = (int) ($counts['pending'] ?? 0);
        $inProgress = (int) ($counts['in_progress'] ?? 0);
        $abnormal = $this->org->applyEquipments(Equipment::query())->whereIn('status', ['repairing', 'scrapped'])->count();

        $buckets = ['已逾期' => 0, '7 天内' => 0, '8–14 天' => 0, '15–30 天' => 0];
        $today = now()->startOfDay();
        foreach (MaintenancePlan::query()->where('is_active', true)->whereNotNull('next_due_at')->get() as $plan) {
            $due = $plan->next_due_at->copy()->startOfDay();
            if ($due->lt($today)) {
                $buckets['已逾期']++;
            } elseif ($due->lte($today->copy()->addDays(7))) {
                $buckets['7 天内']++;
            } elseif ($due->lte($today->copy()->addDays(14))) {
                $buckets['8–14 天']++;
            } elseif ($due->lte($today->copy()->addDays(30))) {
                $buckets['15–30 天']++;
            }
        }
        $trend = $this->trend(array_keys($buckets), [
            $this->series('保养计划', array_values($buckets), 'bar', '#f59e0b'),
        ], '项', '未来 30 天到期 '.array_sum(array_slice($buckets, 1)).' 项');

        return [
            'meta' => $this->meta(
                '维修技师 · 工单视图',
                '先接单，再按到期顺序干',
                '左侧看未来 30 天保养到期节奏；右侧先处理待接单、维修中和异常设备。',
                '未来 30 天保养到期',
                '按保养计划下次到期日分桶，已逾期单独提示。',
                '维修工单结构',
                '待接单、维修中、已完成，判断班组在手工作量。',
                '按停线风险和到期时间排序。',
                ['已逾期保养优先级高于未到期计划。', '维修中工单要记录停机原因和实际工时。', '完成后回填保养计划的下次到期日。']
            ),
            'trend' => $trend,
            'breakdown' => $this->packBreakdown(
                $this->statusItems($counts, self::MRO_STATUS, [
                    'pending' => 'warning', 'in_progress' => 'primary', 'done' => 'success',
                ]),
                '张',
                '工单结构用于判断维修班组是否被突发维修占满。'
            ),
            'actions' => $this->pickActions([
                $pending > 0 ? $this->act('先接待处理工单', "{$pending} 张工单待接单", 'warning', 'fa-inbox', 'mes.maintenance.orders', [], "{$pending} 张") : null,
                $inProgress > 0 ? $this->act('推进维修中工单', "{$inProgress} 张工单维修中", 'primary', 'fa-wrench', 'mes.maintenance.orders', [], "{$inProgress} 张") : null,
                $abnormal > 0 ? $this->act('查看异常设备', "{$abnormal} 台设备处于异常状态", 'danger', 'fa-triangle-exclamation', 'mes.equipment.index', [], "{$abnormal} 台") : null,
                $this->act('核对保养计划', '按到期日安排本周保养', 'info', 'fa-calendar-check', 'mes.maintenance.plans'),
                $this->act('查看备件与工装', '确认维修所需备件/工装可用', 'secondary', 'fa-toolbox', 'mes.master.toolings.index'),
            ]),
            'table_title' => '关联工单',
        ];
    }

    /** @return array<string, mixed> */
    private function quality(Carbon $start): array
    {
        $pendingInspections = $this->org->applyInspections(Inspection::query())->whereNull('result')->count();
        $pendingMrb = MrbReview::query()->whereIn('status', ['draft', 'pending', 'open'])->count();
        $openSpc = SpcAlarm::query()->where('status', 'open')->count();
        $quarantine = Quarantine::query()->where('status', 'quarantined')->count();

        $pass = $this->countSeries(Inspection::class, 'inspected_at', $start, function (Builder $q): void {
            $this->org->applyInspections($q);
            $q->where('result', 'pass');
        });
        $fail = $this->countSeries(Inspection::class, 'inspected_at', $start, function (Builder $q): void {
            $this->org->applyInspections($q);
            $q->where('result', 'fail');
        });
        $trend = $this->trend($this->dayLabels($start), [
            $this->series('合格', $pass, 'bar', '#16a34a'),
            $this->series('不合格', $fail, 'bar', '#ef4444'),
        ], '批', '近 14 天不合格 '.array_sum($fail).' 批');

        $defectRows = Defect::query()
            ->whereBetween('created_at', [$start->copy()->startOfDay(), now()->endOfDay()])
            ->selectRaw('defect_code, sum(qty) as q, count(*) as c')
            ->groupBy('defect_code')
            ->orderByDesc('q')
            ->limit(5)
            ->get();
        $defectLabels = [
            'WELD-COLD' => '虚焊 / 冷焊', 'SOLDER-BRIDGE' => '连锡短路',
            'COMP-SHIFT' => '元件偏移', 'SCRATCH' => '外观划伤',
            'FUNC-FAIL' => '功能不通', 'DF-SOLDER' => 'DF 焊接',
        ];
        $items = $defectRows->map(fn ($r): array => [
            'label' => $defectLabels[$r->defect_code] ?? $r->defect_code,
            'value' => (float) $r->q,
            'hint' => (int) $r->c.' 笔缺陷',
            'tone' => 'danger',
        ])->all();

        return [
            'meta' => $this->meta(
                '质量经理 · 质量视图',
                '先堵不合格，再追根因',
                '左侧看检验放行与不合格趋势；右侧先处理待判定、MRB、SPC 和隔离。',
                '近 14 天检验合格 vs 不合格',
                '按检验完成时间统计，未判定检验不计入趋势。',
                '缺陷 Top5',
                '按缺陷数量汇总近 14 天缺陷，定位主要质量损失。',
                '按质量风险排序。',
                ['待判定检验会阻塞入库和工单关闭。', 'MRB 未结论时，隔离库存不能默认可用。', 'SPC 告警要区分规格超差和过程失控。']
            ),
            'trend' => $trend,
            'breakdown' => $this->packBreakdown($items, '件', '只统计近 14 天创建的缺陷记录。'),
            'actions' => $this->pickActions([
                $pendingInspections > 0 ? $this->act('判定待检批次', "{$pendingInspections} 批检验待判定", 'warning', 'fa-clipboard-check', 'mes.quality.inspections.index', [], "{$pendingInspections} 批") : null,
                $pendingMrb > 0 ? $this->act('推进 MRB 评审', "{$pendingMrb} 个 MRB 待评审", 'danger', 'fa-people-group', 'mes.quality.mrb.index', [], "{$pendingMrb} 个") : null,
                $openSpc > 0 ? $this->act('处理 SPC 告警', "{$openSpc} 条 SPC 告警未关闭", 'danger', 'fa-chart-line', 'mes.quality.spc.index', [], "{$openSpc} 条") : null,
                $quarantine > 0 ? $this->act('清理隔离库存', "{$quarantine} 个批次仍隔离", 'warning', 'fa-ban', 'mes.quality.quarantines.index', [], "{$quarantine} 批") : null,
                $this->act('查看缺陷分析', '按缺陷代码和工序复盘 Top 问题', 'info', 'fa-magnifying-glass-chart', 'mes.quality.defects.index'),
                $this->act('查看 SPC 控制图', '检查过程能力与告警趋势', 'secondary', 'fa-chart-line', 'mes.quality.spc.index'),
            ]),
            'table_title' => '关联工单',
        ];
    }

    /** @return array<string, mixed> */
    private function inspection(Carbon $start): array
    {
        $pending = $this->org->applyInspections(Inspection::query())->whereNull('result')->count();
        $oqcPending = Inspection::query()->where('type', 'OQC')->whereNull('result')->count();
        $quarantine = Quarantine::query()->where('status', 'quarantined')->count();
        $spc = SpcAlarm::query()->where('status', 'open')->count();

        $series = [];
        foreach (['IQC' => '#2563eb', 'IPQC' => '#7c3aed', 'OQC' => '#f59e0b'] as $type => $color) {
            $series[] = $this->series($type, $this->countSeries(
                Inspection::class,
                'created_at',
                $start,
                function (Builder $q) use ($type): void {
                    $this->org->applyInspections($q);
                    $q->where('type', $type);
                }
            ), 'bar', $color);
        }
        $trend = $this->trend($this->dayLabels($start), $series, '批', '近 14 天共 '.array_sum($series[0]['data']).' 批 IQC');

        $resultCounts = $this->org->applyInspections(Inspection::query())
            ->selectRaw("coalesce(result, 'pending') as k, count(*) as c")
            ->groupBy('k')->pluck('c', 'k')->all();
        $items = [
            ['label' => '合格', 'value' => (int) ($resultCounts['pass'] ?? 0), 'hint' => '已判定合格', 'tone' => 'success'],
            ['label' => '不合格', 'value' => (int) ($resultCounts['fail'] ?? 0), 'hint' => '已判定不合格', 'tone' => 'danger'],
            ['label' => '待判定', 'value' => (int) ($resultCounts['pending'] ?? 0), 'hint' => '尚未录入结果', 'tone' => 'warning'],
        ];

        return [
            'meta' => $this->meta(
                '检验员 · 检验视图',
                '先判待检，再交 OQC',
                '左侧看 IQC / IPQC / OQC 的检验节奏；右侧先处理待判定、OQC 和隔离。',
                '近 14 天检验类型节奏',
                '按检验单创建日分类型统计，反映检验工作量。',
                '检验结果结构',
                '合格、不合格、待判定的当前分布。',
                '按放行阻塞排序。',
                ['待判定检验优先处理，避免压单。', 'OQC 未提交会阻塞成品入库。', 'SPC 告警要和检验结果一起看。']
            ),
            'trend' => $trend,
            'breakdown' => $this->packBreakdown($items, '批', '待判定越多，放行与入库压力越大。'),
            'actions' => $this->pickActions([
                $pending > 0 ? $this->act('录入待判定检验', "{$pending} 批检验待判定", 'warning', 'fa-clipboard-check', 'mes.quality.inspections.index', [], "{$pending} 批") : null,
                $oqcPending > 0 ? $this->act('提交 OQC 结果', "{$oqcPending} 批 OQC 待提交", 'danger', 'fa-paper-plane', 'mes.quality.inspections.index', [], "{$oqcPending} 批") : null,
                $spc > 0 ? $this->act('确认 SPC 告警', "{$spc} 条 SPC 告警待处理", 'danger', 'fa-chart-line', 'mes.quality.spc.index', [], "{$spc} 条") : null,
                $quarantine > 0 ? $this->act('查看隔离批次', "{$quarantine} 个批次隔离中", 'info', 'fa-ban', 'mes.quality.quarantines.index', [], "{$quarantine} 批") : null,
                $this->act('查看抽样方案', '确认 AQL 与抽样数量', 'secondary', 'fa-dice', 'mes.quality.sampling.index'),
            ]),
            'table_title' => '关联工单',
        ];
    }

    /** @return array<string, mixed> */
    private function document(Carbon $start): array
    {
        $counts = DocumentVersion::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status')->all();
        $pending = (int) ($counts['pending'] ?? 0);
        $unsigned = DocumentVersion::query()
            ->where('status', 'effective')
            ->whereDoesntHave('signatures', fn (Builder $q) => $q->where('action', 'acknowledge'))
            ->count();
        $effective = (int) ($counts['effective'] ?? 0);
        $obsolete = (int) ($counts['obsolete'] ?? 0);

        $trend = $this->trend($this->dayLabels($start), [
            $this->series('新增版本', $this->countSeries(DocumentVersion::class, 'created_at', $start), 'bar', '#2563eb'),
            $this->series('完成签阅', $this->countSeries(
                DocumentSignature::class,
                'signed_at',
                $start,
                fn (Builder $q) => $q->whereNotNull('signed_at')
            ), 'line', '#16a34a'),
        ], '份', '峰值 '.$this->dailyPeak($start, DocumentVersion::class, 'created_at').' 份/日');

        return [
            'meta' => $this->meta(
                '文控员 · 文档视图',
                '先批新版，再清旧版',
                '左侧看版本发布与签阅节奏；右侧先处理待审批、待阅读和作废清理。',
                '近 14 天版本 vs 签阅',
                '新增版本按创建日统计，签阅按实际签名时间统计。',
                '文档状态结构',
                '草稿、待审批、生效、驳回、作废的当前分布。',
                '按受控风险排序。',
                ['待审批文档不发布，现场只能执行旧版。', '待阅读确认要覆盖到岗位，不只是签名数量。', '作废文档要确认现场纸档已回收。']
            ),
            'trend' => $trend,
            'breakdown' => $this->packBreakdown(
                $this->statusItems($counts, self::DOC_STATUS, [
                    'draft' => 'secondary', 'pending' => 'warning', 'effective' => 'success',
                    'rejected' => 'danger', 'obsolete' => 'info',
                ]),
                '份',
                '生效版本占比越高，现场执行口径越稳定。'
            ),
            'actions' => $this->pickActions([
                $pending > 0 ? $this->act('审批待发布文档', "{$pending} 份文档待审批", 'warning', 'fa-file-circle-check', 'mes.documents.index', [], "{$pending} 份") : null,
                $unsigned > 0 ? $this->act('催阅读确认', "{$unsigned} 条签阅记录未完成", 'danger', 'fa-signature', 'mes.documents.signatures', [], "{$unsigned} 条") : null,
                $effective > 0 ? $this->act('核对生效版本', "{$effective} 份文档处于生效状态", 'success', 'fa-file-shield', 'mes.documents.index', [], "{$effective} 份") : null,
                $obsolete > 0 ? $this->act('清理作废文档', "{$obsolete} 份文档已作废，确认现场回收", 'info', 'fa-box-archive', 'mes.documents.index', [], "{$obsolete} 份") : null,
                $this->act('查看签阅记录', '按文档和岗位检查签阅覆盖', 'secondary', 'fa-list-check', 'mes.documents.signatures'),
            ]),
            'table_title' => '关联工单',
        ];
    }

    /** @return array<string, mixed> */
    private function calibration(Carbon $start): array
    {
        $total = Tooling::query()->count();
        $expired = Tooling::query()->where('status', 'expired')->count();
        $due7 = Tooling::query()->whereNotNull('next_calibration_at')
            ->whereBetween('next_calibration_at', [now()->startOfDay(), now()->addDays(7)->endOfDay()])->count();
        $due30 = Tooling::query()->whereNotNull('next_calibration_at')
            ->whereBetween('next_calibration_at', [now()->startOfDay(), now()->addDays(30)->endOfDay()])->count();
        $noPlan = Tooling::query()->whereNull('next_calibration_at')->count();

        $buckets = [
            '已过期' => $expired,
            '7 天内' => $due7,
            '8–30 天' => max(0, $due30 - $due7),
            '未排期' => $noPlan,
        ];
        $trend = $this->trend(array_keys($buckets), [
            $this->series('量具数量', array_values($buckets), 'bar', '#f59e0b'),
        ], '台', '已过期 '.$expired.' 台 / 7 天内 '.$due7.' 台');

        $statusCounts = Tooling::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status')->all();

        return [
            'meta' => $this->meta(
                '计量员 · 校准视图',
                '先清过期，再排到期',
                '左侧看校准到期结构；右侧先处理过期、7 天内到期和未排期量具。',
                '校准到期结构',
                '按下次校准日分桶，未设置下次校准日的量具单独提示。',
                '量具状态结构',
                '在用与过期量具的当前分布。',
                '按计量风险排序。',
                ['过期量具立即停用并挂标识。', '7 天内到期要提前送检，避免产线断档。', '未排期量具先补校准周期。']
            ),
            'trend' => $trend,
            'breakdown' => $this->packBreakdown(
                $this->statusItems($statusCounts, ['active' => '在用', 'expired' => '已过期'], [
                    'active' => 'success', 'expired' => 'danger',
                ]),
                '台',
                '状态结构用于判断台账健康度。'
            ),
            'actions' => $this->pickActions([
                $expired > 0 ? $this->act('停用过期量具', "{$expired} 台量具已过期", 'danger', 'fa-ban', 'mes.master.toolings.index', [], "{$expired} 台") : null,
                $due7 > 0 ? $this->act('送检 7 天内到期量具', "{$due7} 台量具 7 天内到期", 'warning', 'fa-gauge-high', 'mes.master.toolings.index', [], "{$due7} 台") : null,
                $due30 > 0 ? $this->act('安排 30 天校准计划', "{$due30} 台量具 30 天内到期", 'primary', 'fa-calendar-check', 'mes.master.toolings.index', [], "{$due30} 台") : null,
                $noPlan > 0 ? $this->act('补齐量具校准周期', "{$noPlan} 台量具未设置下次校准日", 'info', 'fa-ruler-combined', 'mes.master.toolings.index', [], "{$noPlan} 台") : null,
                $this->act('查看待检批次', '校准不合格会影响检验放行', 'secondary', 'fa-clipboard-check', 'mes.quality.inspections.index'),
            ]),
            'table_title' => '关联工单',
        ];
    }

    /** @return array<string, mixed> */
    private function fallback(): array
    {
        return [
            'meta' => $this->meta(
                '岗位工作台',
                '先看结果，再处理异常',
                '当前岗位暂未配置专用洞察，先使用通用工单视图。',
                '近 14 天趋势',
                '按岗位相关业务日期统计。',
                '结构分布',
                '当前业务状态分布。',
                '按优先级排序。',
                ['先处理逾期和阻塞项。']
            ),
            'trend' => $this->trend($this->dayLabels(now()->startOfDay()->subDays(13)), [], '单', '暂无趋势数据'),
            'breakdown' => $this->packBreakdown([], '单', '暂无结构数据。'),
            'actions' => [$this->act('查看我的工单', '从工单列表开始处理', 'primary', 'fa-list', 'mes.work-orders.index')],
            'table_title' => '我的工单',
        ];
    }

    private function tableFor(string $workspace): ?array
    {
        return match ($workspace) {
            'plan' => $this->planTable(),
            'material' => $this->materialTable(),
            'leader' => $this->leaderTable(),
            'warehouse' => $this->warehouseTable(),
            'engineering' => $this->engineeringTable(),
            'equipment' => $this->equipmentTable(),
            'maintenance' => $this->maintenanceTable(),
            'quality' => $this->qualityTable(),
            'inspection' => $this->inspectionTable(),
            'document' => $this->documentTable(),
            'calibration' => $this->calibrationTable(),
            default => null,
        };
    }

    private function planTable(): array
    {
        $orders = $this->org->applyWorkOrders(WorkOrder::query())
            ->whereIn('status', ['draft', 'released', 'in_progress'])
            ->with('product')
            ->orderByRaw('case when plan_end is null then 1 else 0 end')
            ->orderBy('plan_end')
            ->limit(8)
            ->get();

        $rows = $orders->map(fn (WorkOrder $o): array => [
            'no' => $o->order_no,
            'no_url' => route('mes.work-orders.show', $o),
            'product' => $o->product?->name ?? '—',
            'status' => self::WO_STATUS[$o->status] ?? $o->status,
            'status_tone' => match ($o->status) {
                'draft' => 'secondary', 'released' => 'primary',
                'in_progress' => 'info', 'completed' => 'success',
                'cancelled' => 'danger', default => 'secondary',
            },
            'due' => $this->fmt($o->plan_end),
            'progress' => $o->progress.'%',
        ])->all();

        return $this->table(
            '重点工单',
            '按计划完工日与交期风险排序，最多显示 8 张。',
            [
                ['key' => 'no', 'label' => '工单', 'type' => 'link'],
                ['key' => 'product', 'label' => '产品'],
                ['key' => 'status', 'label' => '状态', 'type' => 'badge'],
                ['key' => 'due', 'label' => '计划完工'],
                ['key' => 'progress', 'label' => '完成进度'],
            ],
            $rows,
            'mes.work-orders.index',
            '全部工单'
        );
    }

    private function materialTable(): array
    {
        $issues = MaterialIssue::query()
            ->whereIn('status', ['draft', 'partial'])
            ->withCount('lines')
            ->with('workOrder')
            ->orderBy('created_at')
            ->limit(8)
            ->get();

        if ($issues->isEmpty()) {
            $shortages = Material::query()
                ->whereColumn('stock_qty', '<', 'safety_stock')
                ->orderByRaw('(safety_stock - stock_qty) DESC')
                ->limit(8)
                ->get();
            $rows = $shortages->map(fn (Material $m): array => [
                'no' => $m->name,
                'no_url' => route('mes.master.materials.index'),
                'code' => $m->code,
                'stock' => $this->qty($m->stock_qty).' '.$m->unit,
                'safety' => $this->qty($m->safety_stock).' '.$m->unit,
                'gap' => $this->qty(max(0, (float) $m->safety_stock - (float) $m->stock_qty)).' '.$m->unit,
            ])->all();

            return $this->table(
                '库存缺口 Top8',
                '当前没有待发料单，改为显示低于安全库存的物料。',
                [
                    ['key' => 'no', 'label' => '物料', 'type' => 'link'],
                    ['key' => 'code', 'label' => '物料编码'],
                    ['key' => 'stock', 'label' => '现有库存'],
                    ['key' => 'safety', 'label' => '安全库存'],
                    ['key' => 'gap', 'label' => '缺口'],
                ],
                $rows,
                'mes.master.materials.index',
                '全部物料'
            );
        }

        $rows = $issues->map(fn (MaterialIssue $issue): array => [
            'no' => $issue->issue_no,
            'no_url' => route('mes.issues.show', $issue),
            'order' => $issue->workOrder?->order_no ?? '—',
            'status' => $issue->status === 'partial' ? '部分发料' : '待发料',
            'status_tone' => $issue->status === 'partial' ? 'warning' : 'danger',
            'lines' => $issue->lines_count.' 行',
            'date' => $this->fmt($issue->created_at, 'm-d H:i'),
        ])->all();

        return $this->table(
            '待发料清单',
            '按创建时间排序，优先处理未发和部分发料的领料单。',
            [
                ['key' => 'no', 'label' => '领料单', 'type' => 'link'],
                ['key' => 'order', 'label' => '关联工单'],
                ['key' => 'status', 'label' => '状态', 'type' => 'badge'],
                ['key' => 'lines', 'label' => '明细行'],
                ['key' => 'date', 'label' => '创建时间'],
            ],
            $rows,
            'mes.issues.index',
            '全部领料单'
        );
    }

    private function leaderTable(): array
    {
        $ops = WorkOrderOperation::query()
            ->whereHas('workOrder', fn (Builder $q) => $this->org->applyWorkOrders($q))
            ->whereIn('status', ['pending', 'dispatched', 'in_progress'])
            ->with(['workOrder', 'workCenter'])
            ->orderByRaw("case status when 'pending' then 1 when 'dispatched' then 2 else 3 end")
            ->orderBy('id')
            ->limit(8)
            ->get();

        $rows = $ops->map(fn (WorkOrderOperation $op): array => [
            'no' => $op->workOrder?->order_no ?? '—',
            'no_url' => $op->workOrder ? route('mes.work-orders.show', $op->workOrder) : route('mes.work-orders.index'),
            'op' => $op->op_no.' '.$op->op_name,
            'center' => $op->workCenter?->name ?? '—',
            'status' => self::OP_STATUS[$op->status] ?? $op->status,
            'status_tone' => match ($op->status) {
                'pending' => 'danger', 'dispatched' => 'warning',
                'in_progress' => 'primary', 'done' => 'success', default => 'secondary',
            },
            'qty' => $this->qty($op->plan_qty).' / '.$this->qty($op->done_qty),
        ])->all();

        return $this->table(
            '待派工/在制工序',
            '按待派、已派、加工中排序，优先处理未指定人员的工序。',
            [
                ['key' => 'no', 'label' => '工单', 'type' => 'link'],
                ['key' => 'op', 'label' => '工序'],
                ['key' => 'center', 'label' => '工作中心'],
                ['key' => 'status', 'label' => '状态', 'type' => 'badge'],
                ['key' => 'qty', 'label' => '计划 / 完成'],
            ],
            $rows,
            'mes.work-orders.index',
            '全部工单'
        );
    }

    private function warehouseTable(): array
    {
        $issueRows = MaterialIssue::query()
            ->whereIn('status', ['draft', 'partial'])
            ->withCount('lines')
            ->with('workOrder')
            ->latest('created_at')
            ->limit(5)
            ->get()
            ->map(fn (MaterialIssue $issue): array => [
                'no' => $issue->issue_no,
                'no_url' => route('mes.issues.show', $issue),
                'type' => '领料出库',
                'type_tone' => 'primary',
                'order' => $issue->workOrder?->order_no ?? '—',
                'status' => $issue->status === 'partial' ? '部分发料' : '待发料',
                'status_tone' => 'warning',
                'qty' => $issue->lines_count.' 行',
                'date' => $this->fmt($issue->created_at, 'm-d H:i'),
                'sort_at' => $issue->created_at?->timestamp ?? 0,
            ]);

        $receiptRows = FinishedReceipt::query()
            ->where('received_at', '>=', now()->startOfDay())
            ->with('workOrder')
            ->latest('received_at')
            ->limit(5)
            ->get()
            ->map(fn (FinishedReceipt $receipt): array => [
                'no' => $receipt->receipt_no,
                'no_url' => route('mes.receipts.index'),
                'type' => '成品入库',
                'type_tone' => 'success',
                'order' => $receipt->workOrder?->order_no ?? '—',
                'status' => '已入库',
                'status_tone' => 'success',
                'qty' => $this->qty($receipt->qty),
                'date' => $this->fmt($receipt->received_at, 'm-d H:i'),
                'sort_at' => $receipt->received_at?->timestamp ?? 0,
            ]);

        $rows = $issueRows->concat($receiptRows)->sortByDesc('sort_at')->take(8)->values()->all();

        return $this->table(
            '今日仓库作业',
            '合并待发料单与今日成品入库，按发生时间倒序。',
            [
                ['key' => 'no', 'label' => '单号', 'type' => 'link'],
                ['key' => 'type', 'label' => '类型', 'type' => 'badge'],
                ['key' => 'order', 'label' => '关联工单'],
                ['key' => 'status', 'label' => '状态', 'type' => 'badge'],
                ['key' => 'qty', 'label' => '数量 / 行'],
                ['key' => 'date', 'label' => '时间'],
            ],
            $rows,
            'mes.receipts.index',
            '成品入库单'
        );
    }

    private function engineeringTable(): array
    {
        $ecns = Ecn::query()
            ->whereIn('status', ['draft', 'reviewing', 'approved'])
            ->with('product')
            ->orderByRaw("case status when 'draft' then 1 when 'reviewing' then 2 when 'approved' then 3 else 4 end")
            ->latest('created_at')
            ->limit(8)
            ->get();

        $rows = $ecns->map(fn (Ecn $ecn): array => [
            'no' => $ecn->ecn_no,
            'no_url' => route('mes.master.ecns.show', $ecn),
            'title' => $ecn->title,
            'type' => Ecn::TYPES[$ecn->type] ?? $ecn->type,
            'status' => self::ECN_STATUS[$ecn->status] ?? $ecn->status,
            'status_tone' => match ($ecn->status) {
                'draft' => 'secondary', 'reviewing' => 'warning',
                'approved' => 'info', 'applied' => 'success', 'rejected' => 'danger', default => 'secondary',
            },
            'date' => $this->fmt($ecn->created_at, 'm-d'),
        ])->all();

        return $this->table(
            '待处理 ECN',
            '草稿、评审中、已审批优先；生效变更可作为追溯参考。',
            [
                ['key' => 'no', 'label' => 'ECN', 'type' => 'link'],
                ['key' => 'title', 'label' => '变更标题'],
                ['key' => 'type', 'label' => '变更类型'],
                ['key' => 'status', 'label' => '状态', 'type' => 'badge'],
                ['key' => 'date', 'label' => '创建'],
            ],
            $rows,
            'mes.master.ecns.index',
            '全部 ECN'
        );
    }

    private function equipmentTable(): array
    {
        $equipment = $this->org->applyEquipments(Equipment::query())
            ->whereIn('status', ['repairing', 'scrapped'])
            ->with('workCenter')
            ->orderByRaw("case status when 'repairing' then 1 else 2 end")
            ->limit(8)
            ->get();

        $rows = $equipment->map(fn (Equipment $e): array => [
            'no' => $e->name,
            'no_url' => route('mes.equipment.show', $e),
            'code' => $e->code,
            'status' => self::EQ_STATUS[$e->status] ?? $e->status,
            'status_tone' => match ($e->status) {
                'repairing' => 'danger', 'scrapped' => 'secondary',
                'running' => 'success', 'idle' => 'warning', default => 'secondary',
            },
            'center' => $e->workCenter?->name ?? '—',
            'check' => $this->fmt($e->last_check_at, 'm-d'),
        ])->all();

        return $this->table(
            '异常设备清单',
            '只显示维修中或已报废设备，按状态与设备编码排序。',
            [
                ['key' => 'no', 'label' => '设备', 'type' => 'link'],
                ['key' => 'code', 'label' => '设备编号'],
                ['key' => 'status', 'label' => '状态', 'type' => 'badge'],
                ['key' => 'center', 'label' => '工作中心'],
                ['key' => 'check', 'label' => '最近点检'],
            ],
            $rows,
            'mes.equipment.index',
            '全部设备'
        );
    }

    private function maintenanceTable(): array
    {
        $orders = MaintenanceOrder::query()
            ->whereIn('status', ['pending', 'in_progress'])
            ->with(['equipment', 'assignee'])
            ->orderBy('due_at')
            ->limit(8)
            ->get();

        $rows = $orders->map(fn (MaintenanceOrder $order): array => [
            'no' => $order->order_no,
            'no_url' => route('mes.maintenance.orders'),
            'equipment' => $order->equipment?->name ?? '—',
            'equipment_url' => $order->equipment ? route('mes.equipment.show', $order->equipment) : route('mes.equipment.index'),
            'type' => $order->type === 'cm' ? '故障维修' : '计划保养',
            'status' => self::MRO_STATUS[$order->status] ?? $order->status,
            'status_tone' => match ($order->status) {
                'pending' => 'warning', 'in_progress' => 'primary',
                'done' => 'success', default => 'secondary',
            },
            'assignee' => $order->assignee?->name ?? '未派工',
            'due' => $this->fmt($order->due_at),
        ])->all();

        return $this->table(
            '待接单/维修中工单',
            '按到期日排序，优先处理未接单和维修中工单。',
            [
                ['key' => 'no', 'label' => '工单', 'type' => 'link'],
                ['key' => 'equipment', 'label' => '设备', 'type' => 'link'],
                ['key' => 'type', 'label' => '类型'],
                ['key' => 'status', 'label' => '状态', 'type' => 'badge'],
                ['key' => 'assignee', 'label' => '责任人'],
                ['key' => 'due', 'label' => '到期'],
            ],
            $rows,
            'mes.maintenance.orders',
            '全部维修工单'
        );
    }

    private function qualityTable(): array
    {
        $rows = [];

        MrbReview::query()
            ->whereIn('status', ['draft', 'pending', 'open'])
            ->with('quarantine')
            ->latest('created_at')
            ->limit(2)
            ->get()
            ->each(function (MrbReview $mrb) use (&$rows): void {
                $rows[] = [
                    'type' => 'MRB 评审',
                    'type_tone' => 'danger',
                    'no' => $mrb->review_no,
                    'no_url' => route('mes.quality.mrb.index'),
                    'related' => $mrb->quarantine?->quarantine_no ?? '—',
                    'status' => '待评审',
                    'status_tone' => 'danger',
                    'date' => $this->fmt($mrb->meeting_at ?? $mrb->created_at, 'm-d H:i'),
                ];
            });

        Quarantine::query()
            ->where('status', 'quarantined')
            ->with('workOrder')
            ->latest('quarantined_at')
            ->limit(3)
            ->get()
            ->each(function (Quarantine $q) use (&$rows): void {
                $rows[] = [
                    'type' => '隔离批次',
                    'type_tone' => 'warning',
                    'no' => $q->quarantine_no,
                    'no_url' => route('mes.quality.quarantines.show', $q),
                    'related' => $q->workOrder?->order_no ?? $q->lot_no ?? '—',
                    'status' => $q->statusLabel(),
                    'status_tone' => 'warning',
                    'date' => $this->fmt($q->quarantined_at, 'm-d H:i'),
                ];
            });

        SpcAlarm::query()
            ->where('status', 'open')
            ->latest('created_at')
            ->limit(3)
            ->get()
            ->each(function (SpcAlarm $alarm) use (&$rows): void {
                $rows[] = [
                    'type' => 'SPC 告警',
                    'type_tone' => 'danger',
                    'no' => $alarm->inspection_no,
                    'no_url' => route('mes.quality.spc.index'),
                    'related' => $alarm->item_name.' '.$alarm->value,
                    'status' => '未关闭',
                    'status_tone' => 'danger',
                    'date' => $this->fmt($alarm->created_at, 'm-d H:i'),
                ];
            });

        $this->org->applyInspections(Inspection::query())
            ->whereNull('result')
            ->with('workOrder')
            ->oldest('created_at')
            ->limit(4)
            ->get()
            ->each(function (Inspection $i) use (&$rows): void {
                $rows[] = [
                    'type' => '待判定检验',
                    'type_tone' => 'warning',
                    'no' => $i->inspection_no,
                    'no_url' => route('mes.quality.inspections.show', $i),
                    'related' => $i->workOrder?->order_no ?? $i->lot_no ?? '—',
                    'status' => '待判定',
                    'status_tone' => 'warning',
                    'date' => $this->fmt($i->created_at, 'm-d H:i'),
                ];
            });

        return $this->table(
            '质量待处理清单',
            '按 MRB、隔离、SPC、待判定检验排序，最多显示 8 条。',
            [
                ['key' => 'type', 'label' => '类型', 'type' => 'badge'],
                ['key' => 'no', 'label' => '单号', 'type' => 'link'],
                ['key' => 'related', 'label' => '关联对象'],
                ['key' => 'status', 'label' => '状态', 'type' => 'badge'],
                ['key' => 'date', 'label' => '时间'],
            ],
            $rows,
            'mes.quality.inspections.index',
            '全部检验单'
        );
    }

    private function inspectionTable(): array
    {
        $pending = $this->org->applyInspections(Inspection::query())
            ->whereNull('result')
            ->with('workOrder')
            ->oldest('created_at')
            ->limit(8)
            ->get();

        $inspections = $pending->isNotEmpty()
            ? $pending
            : $this->org->applyInspections(Inspection::query())
                ->with('workOrder')
                ->latest('inspected_at')
                ->limit(8)
                ->get();

        $rows = $inspections->map(fn (Inspection $i): array => [
            'no' => $i->inspection_no,
            'no_url' => route('mes.quality.inspections.show', $i),
            'type' => $i->type,
            'order' => $i->workOrder?->order_no ?? '—',
            'status' => match ($i->result) {
                'pass' => '合格', 'fail' => '不合格', default => '待判定',
            },
            'status_tone' => match ($i->result) {
                'pass' => 'success', 'fail' => 'danger', default => 'warning',
            },
            'date' => $this->fmt($i->inspected_at ?? $i->created_at, 'm-d H:i'),
        ])->all();

        return $this->table(
            $pending->isNotEmpty() ? '待判定检验单' : '最近检验单',
            $pending->isNotEmpty() ? '按创建时间排序，先录入待判定检验结果。' : '当前没有待判定检验，显示最近完成的检验记录。',
            [
                ['key' => 'no', 'label' => '检验单', 'type' => 'link'],
                ['key' => 'type', 'label' => '类型'],
                ['key' => 'order', 'label' => '关联工单'],
                ['key' => 'status', 'label' => '结果', 'type' => 'badge'],
                ['key' => 'date', 'label' => '检验时间'],
            ],
            $rows,
            'mes.quality.inspections.index',
            '全部检验单'
        );
    }

    private function documentTable(): array
    {
        $rows = [];

        DocumentVersion::query()
            ->where('status', 'pending')
            ->with('sop')
            ->oldest('submitted_at')
            ->limit(4)
            ->get()
            ->each(function (DocumentVersion $v) use (&$rows): void {
                $rows[] = [
                    'no' => $v->sop?->code ?? 'SOP-'.$v->sop_document_id,
                    'no_url' => route('mes.documents.show', $v->sop_document_id),
                    'version' => $v->version_no,
                    'title' => $v->title,
                    'status' => '待审批',
                    'status_tone' => 'warning',
                    'date' => $this->fmt($v->submitted_at, 'm-d'),
                    'todo' => '审批发布',
                ];
            });

        $take = max(0, 8 - count($rows));
        if ($take > 0) {
            DocumentVersion::query()
                ->where('status', 'effective')
                ->whereDoesntHave('signatures', fn (Builder $q) => $q->where('action', 'acknowledge'))
                ->with('sop')
                ->orderBy('effective_on')
                ->limit($take)
                ->get()
                ->each(function (DocumentVersion $v) use (&$rows): void {
                    $rows[] = [
                        'no' => $v->sop?->code ?? 'SOP-'.$v->sop_document_id,
                        'no_url' => route('mes.documents.show', $v->sop_document_id),
                        'version' => $v->version_no,
                        'title' => $v->title,
                        'status' => '待阅读',
                        'status_tone' => 'danger',
                        'date' => $this->fmt($v->effective_on, 'm-d'),
                        'todo' => '催阅读',
                    ];
                });
        }

        return $this->table(
            '待审批/待阅读文档',
            '待审批版本优先，其后是尚未完成阅读确认的生效版本。',
            [
                ['key' => 'no', 'label' => '文档', 'type' => 'link'],
                ['key' => 'version', 'label' => '版本'],
                ['key' => 'title', 'label' => '标题'],
                ['key' => 'status', 'label' => '状态', 'type' => 'badge'],
                ['key' => 'date', 'label' => '提交/生效'],
                ['key' => 'todo', 'label' => '待办'],
            ],
            $rows,
            'mes.documents.index',
            '全部文档'
        );
    }

    private function calibrationTable(): array
    {
        $toolings = Tooling::query()
            ->where('category', 'gauge')
            ->orderByRaw('case when next_calibration_at is null then 1 else 0 end')
            ->orderBy('next_calibration_at')
            ->limit(8)
            ->get();
        $today = now()->startOfDay();

        $rows = $toolings->map(function (Tooling $t) use ($today): array {
            $days = $t->next_calibration_at !== null
                ? (int) $today->diffInDays($t->next_calibration_at->copy()->startOfDay(), false)
                : null;

            return [
                'no' => $t->name,
                'no_url' => route('mes.master.toolings.show', $t),
                'code' => $t->code,
                'status' => $t->status === 'expired' ? '已过期' : ($t->next_calibration_at === null ? '未排期' : '在用'),
                'status_tone' => $t->status === 'expired' ? 'danger' : ($t->next_calibration_at === null ? 'warning' : 'success'),
                'due' => $this->fmt($t->next_calibration_at),
                'remaining' => $days === null ? '未排期' : ($days < 0 ? '已过期 '.abs($days).' 天' : ($days === 0 ? '今天' : $days.' 天')),
            ];
        })->all();

        return $this->table(
            '量具校准清单',
            '按下次校准日排序，未排期量具排最后；先处理已过期。',
            [
                ['key' => 'no', 'label' => '量具', 'type' => 'link'],
                ['key' => 'code', 'label' => '编号'],
                ['key' => 'status', 'label' => '状态', 'type' => 'badge'],
                ['key' => 'due', 'label' => '下次校准'],
                ['key' => 'remaining', 'label' => '剩余'],
            ],
            $rows,
            'mes.master.toolings.index',
            '全部量具'
        );
    }

    private function table(
        string $title,
        string $subtitle,
        array $columns,
        array $rows,
        string $linkRoute,
        string $linkLabel,
        array $linkParams = []
    ): array {
        return [
            'title' => $title,
            'subtitle' => $subtitle,
            'columns' => $columns,
            'rows' => array_slice($rows, 0, 8),
            'link' => route($linkRoute, $linkParams),
            'link_label' => $linkLabel,
        ];
    }

    /** @param array<int, array<string, mixed>> $series */
    private function trend(array $labels, array $series, string $unit, string $summary): array
    {
        foreach ($series as &$s) {
            $s['data'] = array_map(fn ($v) => is_float($v) ? round($v, 1) : (int) $v, $s['data']);
        }
        unset($s);

        return compact('labels', 'series', 'unit', 'summary');
    }

    /** @return array{label:string,data:array<int,int|float>,type:string,color:string} */
    private function series(string $label, array $data, string $type, string $color): array
    {
        return compact('label', 'data', 'type', 'color');
    }

    /** @return array<int, string> */
    private function dayLabels(Carbon $start): array
    {
        $labels = [];
        for ($i = 0; $i < self::TREND_DAYS; $i++) {
            $labels[] = $start->copy()->addDays($i)->format('m-d');
        }

        return $labels;
    }

    /** @return array<int, string> */
    private function dayKeys(Carbon $start): array
    {
        $keys = [];
        for ($i = 0; $i < self::TREND_DAYS; $i++) {
            $keys[] = $start->copy()->addDays($i)->format('Y-m-d');
        }

        return $keys;
    }

    /** @return array<int, int> */
    private function countSeries(string $modelClass, string $dateColumn, Carbon $start, ?callable $scope = null, ?Carbon $end = null): array
    {
        $query = $modelClass::query();
        if ($scope !== null) {
            $scope($query);
        }
        $rows = $query->whereNotNull($dateColumn)
            ->whereBetween($dateColumn, [$start->copy()->startOfDay(), $end?->copy()->endOfDay() ?? now()->endOfDay()])
            ->selectRaw("date({$dateColumn}) as d, count(*) as c")
            ->groupBy('d')
            ->pluck('c', 'd');

        return array_map(static fn (string $d): int => (int) ($rows[$d] ?? 0), $this->dayKeys($start));
    }

    /** @return array<int, float> */
    private function sumSeries(string $modelClass, string $dateColumn, string $sumColumn, Carbon $start, ?callable $scope = null): array
    {
        $query = $modelClass::query();
        if ($scope !== null) {
            $scope($query);
        }
        $rows = $query->whereNotNull($dateColumn)
            ->whereBetween($dateColumn, [$start->copy()->startOfDay(), now()->endOfDay()])
            ->selectRaw("date({$dateColumn}) as d, coalesce(sum({$sumColumn}), 0) as c")
            ->groupBy('d')
            ->pluck('c', 'd');

        return array_map(static fn (string $d): float => round((float) ($rows[$d] ?? 0), 1), $this->dayKeys($start));
    }

    private function dailyPeak(Carbon $start, string $modelClass, string $dateColumn, ?callable $scope = null): int
    {
        $series = $this->countSeries($modelClass, $dateColumn, $start, $scope);

        return (int) max($series ?: [0]);
    }

    /** @param array<string, int> $counts */
    private function statusItems(array $counts, array $labels, array $tones = []): array
    {
        $items = [];
        foreach ($labels as $key => $label) {
            $value = (int) ($counts[$key] ?? 0);
            if ($value === 0) {
                continue;
            }
            $items[] = [
                'label' => $label,
                'value' => $value,
                'hint' => '当前状态',
                'tone' => $tones[$key] ?? 'primary',
            ];
        }

        return $items;
    }

    /** @param array<int, array<string, mixed>> $items */
    private function packBreakdown(array $items, string $unit, string $note): array
    {
        $total = array_sum(array_map(static fn (array $item): float => (float) ($item['value'] ?? 0), $items));
        $max = max(1, ...array_map(static fn (array $item): float => (float) ($item['value'] ?? 0), $items ?: [['value' => 0]]));

        foreach ($items as &$item) {
            $item['percent'] = round(((float) ($item['value'] ?? 0) / $max) * 100, 1);
        }
        unset($item);

        return ['items' => $items, 'total' => $total, 'unit' => $unit, 'note' => $note];
    }

    /** @param array<int, array<string, mixed>|null> $actions */
    private function pickActions(array $actions, int $limit = 6): array
    {
        $actions = array_values(array_filter($actions));

        return array_slice($actions, 0, $limit);
    }

    /** @return array<string, string> */
    private function act(string $title, string $meta, string $tone, string $icon, string $route, array $params = [], ?string $badge = null): array
    {
        return [
            'title' => $title,
            'meta' => $meta,
            'tone' => $tone,
            'icon' => $icon,
            'url' => route($route, $params),
            'badge' => $badge,
        ];
    }

    /** @return array<string, mixed> */
    private function meta(
        string $eyebrow,
        string $headline,
        string $note,
        string $trendTitle,
        string $trendSub,
        string $breakdownTitle,
        string $breakdownSub,
        string $actionSub,
        array $notes
    ): array {
        return compact(
            'eyebrow', 'headline', 'note',
            'trendTitle', 'trendSub',
            'breakdownTitle', 'breakdownSub',
            'actionSub', 'notes'
        );
    }

    private function fmt(mixed $value, string $format = 'Y-m-d'): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format($format);
        }

        return $value !== null && $value !== '' ? (string) $value : '—';
    }

    private function qty(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }
}
