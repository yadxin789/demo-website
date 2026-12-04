<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\AiInsight;
use App\Modules\Mes\Models\AndonCall;
use App\Modules\Mes\Models\Equipment;
use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Models\Lot;
use App\Modules\Mes\Models\RecallDrill;
use App\Modules\Mes\Models\SopDocument;
use App\Modules\Mes\Models\SpcAlarm;
use App\Modules\Mes\Models\WorkCenter;
use App\Modules\Mes\Models\WorkOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * MES AI 辅助（P2-06）。
 *
 * 四类可复核能力，全部本地可解释计算，不依赖外部大模型：
 *   - schedule：按交期、优先级、进度、缺料、工作中心负载、近期不良给工单打分排序；
 *   - anomaly：汇总设备健康、SPC 告警、安灯、交付延期，输出风险项与动作；
 *   - knowledge：对 SOP、批次/召回、工单、设备、质量做关键词检索，给出带来源的摘录；
 *   - vision：图像质量 + 标准样差异预检，不做缺陷分类。
 * AI 聊天（大模型）仍由 MesAiService 提供，本服务不保存 API Key、不自动改业务单据。
 */
class AiAssistService
{
    public const TYPE_LABELS = AiInsight::TYPES;

    public function __construct(private readonly PredictiveMaintenanceService $predictive)
    {
    }

    /** 总览：各类型最新一条 + 未处理/高风险计数。 */
    public function overview(): array
    {
        $latest = collect(AiInsight::TYPES)->mapWithKeys(function (string $label, string $type) {
            return [$type => AiInsight::query()->where('type', $type)->latest('generated_at')->first()];
        });

        return [
            'latest' => $latest,
            'total' => AiInsight::query()->count(),
            'today' => AiInsight::query()->where('generated_at', '>=', now()->startOfDay())->count(),
            'unacked' => AiInsight::query()->whereNull('acked_at')->count(),
            'high' => AiInsight::query()->whereNull('acked_at')->whereIn('risk_level', ['high', 'critical'])->count(),
            'recent' => AiInsight::query()->latest('generated_at')->limit(10)->get(),
        ];
    }

    /** 排产建议：生成并固化一张分析单。 */
    public function generateSchedule(string $user): AiInsight
    {
        $payload = $this->buildSchedule();
        $risk = $this->riskFromScore((float) ($payload['top_score'] ?? 0));
        $summary = $payload['summary'];

        return $this->store([
            'type' => 'schedule',
            'title' => '排产建议 · ' . $summary['orders'] . ' 张待排工单',
            'risk_level' => $summary['orders'] === 0 ? 'info' : $risk,
            'score' => $summary['orders'] === 0 ? null : $payload['top_score'],
            'summary' => $summary['text'],
            'payload' => $payload,
            'source_count' => $summary['orders'],
            'model' => 'local-rule',
            'generated_by' => $user,
        ]);
    }

    /** 异常预测：设备 + 质量 + 现场 + 交付。 */
    public function generateAnomaly(string $user): AiInsight
    {
        $payload = $this->buildAnomaly();
        $summary = $payload['summary'];

        return $this->store([
            'type' => 'anomaly',
            'title' => '异常预测 · ' . $summary['items'] . ' 项风险',
            'risk_level' => $payload['risk_level'],
            'score' => $summary['items'] === 0 ? null : $payload['top_score'],
            'summary' => $summary['text'],
            'payload' => $payload,
            'source_count' => $summary['scanned'],
            'model' => 'local-rule',
            'generated_by' => $user,
        ]);
    }

    /** 知识问答：本地检索 + 实时数据补充，不调用外部模型。 */
    public function answerKnowledge(string $question, string $user): AiInsight
    {
        $sources = $this->knowledgeSources($question);
        $question = trim($question);

        if ($sources === []) {
            $answer = "没有在 SOP、批次/召回、工单、设备或质量记录中找到与「{$question}」直接相关的依据。\n"
                . "可以换一个更具体的对象（SOP 编号、工单号 WO-…、批次号 LOT-…、设备编码），或到对应业务页面核对。";
        } else {
            $lines = ["在 MES 知识库中检索到 " . count($sources) . " 条相关记录，按匹配度排序："];
            foreach (array_slice($sources, 0, 4) as $i => $source) {
                $lines[] = ($i + 1) . ". 【{$source['type_label']}】《{$source['title']}》"
                    . ($source['ref'] ? "（{$source['ref']}）" : '') . "\n   " . $source['snippet'];
            }
            $lines[] = '以上为系统内受控资料或实时数据摘录；执行前请核对版本、适用范围与数据时点。';
            $answer = implode("\n", $lines);
        }

        return $this->store([
            'type' => 'knowledge',
            'title' => '知识问答 · ' . mb_substr($question, 0, 24),
            'risk_level' => 'info',
            'score' => null,
            'summary' => mb_substr(str_replace("\n", ' ', $answer), 0, 200),
            'payload' => [
                'question' => $question,
                'answer' => $answer,
                'sources' => $sources,
                'mode' => 'local-retrieval',
                'boundary' => '检索式回答，只引用系统内资料；不替代工艺文件与质检员判定。',
            ],
            'source_count' => count($sources),
            'model' => 'local-retrieval',
            'generated_by' => $user,
        ]);
    }

    /**
     * 视觉质检预检：图像质量 + 与标准样的像素差异，不做缺陷分类。
     *
     * @param  string  $checkPath  检测图绝对路径
     * @param  string|null  $refPath  标准样绝对路径
     */
    public function inspectImage(string $checkPath, ?string $refPath, string $user, ?int $workOrderId = null): AiInsight
    {
        $dir = storage_path('app/mes-ai/vision');
        File::ensureDirectoryExists($dir, 0775, true);

        $checkRel = 'mes-ai/vision/' . Str::uuid() . '.' . $this->extension($checkPath);
        File::copy($checkPath, storage_path('app/' . $checkRel));

        $refRel = null;
        if ($refPath !== null) {
            $refRel = 'mes-ai/vision/' . Str::uuid() . '.' . $this->extension($refPath);
            File::copy($refPath, storage_path('app/' . $refRel));
        }

        $analysis = $this->analyseImage($checkPath, $refPath);
        $payload = $analysis + [
            'image_path' => $checkRel,
            'reference_path' => $refRel,
            'work_order_id' => $workOrderId,
            'work_order_no' => $workOrderId ? WorkOrder::query()->whereKey($workOrderId)->value('order_no') : null,
            'boundary' => '本结果只做图像质量与标准样差异预检，不做缺陷分类；是否合格必须由质检员按检验规范复核。',
        ];

        return $this->store([
            'type' => 'vision',
            'title' => '视觉质检 · ' . $analysis['verdict'],
            'risk_level' => $analysis['risk_level'],
            'score' => $analysis['score'],
            'summary' => $analysis['summary'],
            'payload' => $payload,
            'source_count' => $refPath ? 2 : 1,
            'model' => 'local-vision',
            'generated_by' => $user,
        ]);
    }

    public function acknowledge(AiInsight $insight, string $user, ?string $note): AiInsight
    {
        if ($insight->acked_at === null) {
            $insight->update([
                'acked_by' => $user,
                'acked_at' => now(),
                'ack_note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 300) : '已阅',
            ]);
        }

        return $insight->refresh();
    }

    /* ==================== 排产建议 ==================== */

    private function buildSchedule(): array
    {
        $orders = WorkOrder::query()
            ->whereIn('status', ['draft', 'released', 'in_progress'])
            ->with([
                'product:id,code,name',
                'bom.lines.material:id,code,name,stock_qty,unit',
                'operations:id,work_order_id,op_no,op_name,work_center_id,plan_qty,done_qty,status,std_minutes',
            ])
            ->get();

        $centers = WorkCenter::query()->where('status', 'active')->get()->keyBy('id');
        $loads = [];
        foreach ($orders as $order) {
            foreach ($order->operations as $op) {
                $remain = max(0.0, (float) $op->plan_qty - (float) $op->done_qty);
                if ($remain <= 0) {
                    continue;
                }
                $loads[(int) $op->work_center_id] = ($loads[(int) $op->work_center_id] ?? 0)
                    + $remain * max(0.2, (float) $op->std_minutes);
            }
        }

        $capacity = [];
        foreach ($loads as $centerId => $minutes) {
            $center = $centers->get($centerId);
            if (! $center) {
                continue;
            }
            $cap = max(60, (int) $center->daily_capacity);
            $capacity[] = [
                'center' => $center->code . ' ' . $center->name,
                'minutes' => (int) round($minutes),
                'daily_capacity' => $cap,
                'load_pct' => (int) round(min(300, $minutes / $cap * 100)),
            ];
        }
        usort($capacity, fn ($a, $b) => $b['load_pct'] <=> $a['load_pct']);
        $capacityAlerts = array_values(array_filter($capacity, fn ($c) => $c['load_pct'] > 100));

        $items = [];
        foreach ($orders as $order) {
            $plan = (float) $order->plan_qty;
            $done = (float) $order->done_qty;
            $remainQty = max(0.0, $plan - $done);
            $progress = $plan > 0 ? (int) round($done / $plan * 100) : 0;
            $due = $order->plan_end;
            $daysLeft = $due ? (int) Carbon::today()->diffInDays($due->copy()->startOfDay(), false) : null;

            $reasons = [];
            $score = 0.0;

            if ($daysLeft !== null) {
                if ($daysLeft < -3) {
                    $score += 40;
                    $reasons[] = '已超交期 ' . abs($daysLeft) . ' 天';
                } elseif ($daysLeft < 0) {
                    $score += 34;
                    $reasons[] = '已超交期 ' . abs($daysLeft) . ' 天';
                } elseif ($daysLeft === 0) {
                    $score += 30;
                    $reasons[] = '今天到期';
                } elseif ($daysLeft <= 3) {
                    $score += 22;
                    $reasons[] = "{$daysLeft} 天后到期";
                } elseif ($daysLeft <= 7) {
                    $score += 12;
                    $reasons[] = "{$daysLeft} 天后到期";
                }
            }

            $score += max(0, 6 - max(1, (int) $order->priority)) * 2;
            if ($order->status === 'in_progress' && $progress < 50) {
                $score += 8;
                $reasons[] = "已开工但只完成 {$progress}%";
            }
            if ($order->status === 'draft') {
                $score += 4;
                $reasons[] = '还是草稿，尚未下达';
            }

            $shortages = [];
            foreach ($order->bom?->lines ?? [] as $line) {
                $material = $line->material;
                if ($material === null) {
                    continue;
                }
                $need = $remainQty * (float) $line->qty_per * (1 + (float) $line->loss_rate);
                $stock = (float) $material->stock_qty;
                if ($need > $stock + 0.0001) {
                    $shortages[] = [
                        'code' => $material->code,
                        'name' => $material->name,
                        'need' => round($need, 1),
                        'stock' => round($stock, 1),
                        'unit' => $material->unit,
                    ];
                }
            }
            if ($shortages !== []) {
                $score += count($shortages) >= 2 ? 18 : 11;
                $first = $shortages[0];
                $reasons[] = "缺料 {$first['name']}（需 {$first['need']}，库存 {$first['stock']} {$first['unit']}）";
            }

            $orderLoads = [];
            foreach ($order->operations as $op) {
                if ((float) $op->plan_qty - (float) $op->done_qty <= 0) {
                    continue;
                }
                $centerId = (int) $op->work_center_id;
                $center = $centers->get($centerId);
                if ($center) {
                    $cap = max(60, (int) $center->daily_capacity);
                    $ratio = ($loads[$centerId] ?? 0) / $cap * 100;
                    $orderLoads[] = (int) round(min(300, $ratio));
                }
            }
            $maxLoad = $orderLoads === [] ? 0 : max($orderLoads);
            if ($maxLoad > 100) {
                $score += min(8, (int) round(($maxLoad - 100) / 25));
                $reasons[] = $maxLoad >= 300 ? '工作中心负载 ≥300%' : "工作中心负载 {$maxLoad}%";
            }

            $inspections = Inspection::query()->where('work_order_id', $order->id)
                ->where('inspected_at', '>=', now()->subDays(14))->get(['result']);
            $totalInsp = $inspections->count();
            $badInsp = $inspections->whereIn('result', ['fail', 'ng'])->count();
            if ($totalInsp > 0 && $badInsp > 0) {
                $badPct = (int) round($badInsp / $totalInsp * 100);
                $score += min(8, (int) round($badPct / 15));
                $reasons[] = "近 14 天不良检验 {$badInsp}/{$totalInsp}（{$badPct}%）";
            }

            if ($reasons === []) {
                $reasons[] = '交期与物料无明显风险，按正常顺序排产';
            }

            $score = min(100, round($score, 1));
            $items[] = [
                'order_id' => $order->id,
                'order_no' => $order->order_no,
                'product' => trim(($order->product?->code ?? '') . ' ' . ($order->product?->name ?? '')),
                'status' => $order->status,
                'status_label' => $this->workOrderStatus($order->status),
                'plan_qty' => $plan,
                'done_qty' => $done,
                'progress' => $progress,
                'due' => $due?->format('Y-m-d'),
                'days_left' => $daysLeft,
                'priority' => (int) $order->priority,
                'score' => $score,
                'risk_level' => $this->riskFromScore($score),
                'reasons' => array_slice($reasons, 0, 4),
                'action' => $this->scheduleAction($order->status, $shortages !== [], $daysLeft, $maxLoad),
                'shortages' => array_slice($shortages, 0, 4),
                'url' => '/mes/work-orders/' . $order->id,
            ];
        }

        usort($items, fn ($a, $b) => $b['score'] <=> $a['score']);
        $items = array_slice($items, 0, 12);
        foreach ($items as $i => &$item) {
            $item['rank'] = $i + 1;
        }
        unset($item);

        $high = count(array_filter($items, fn ($i) => in_array($i['risk_level'], ['high', 'critical'], true)));
        $overdue = count(array_filter($items, fn ($i) => ($i['days_left'] ?? 0) < 0));
        $shortageCount = count(array_filter($items, fn ($i) => $i['shortages'] !== []));
        $topScore = $items === [] ? 0.0 : (float) $items[0]['score'];

        $summary = [
            'orders' => count($orders),
            'high' => $high,
            'overdue' => $overdue,
            'shortage' => $shortageCount,
            'capacity_alerts' => count($capacityAlerts),
            'text' => $orders->isEmpty()
                ? '当前没有草稿、已下达或生产中的工单，无需排产建议。'
                : '待排 ' . count($orders) . ' 张工单，' . $high . ' 张高优先；超期 ' . $overdue
                    . ' 张、缺料 ' . $shortageCount . ' 张、产能超载 ' . count($capacityAlerts) . ' 个工作中心。',
        ];

        return [
            'generated_at' => now()->format('Y-m-d H:i'),
            'scope' => [
                'draft' => $orders->where('status', 'draft')->count(),
                'released' => $orders->where('status', 'released')->count(),
                'in_progress' => $orders->where('status', 'in_progress')->count(),
            ],
            'summary' => $summary,
            'top_score' => $topScore,
            'items' => $items,
            'capacity' => array_slice($capacity, 0, 8),
            'capacity_alerts' => array_slice($capacityAlerts, 0, 5),
            'method' => '交期 40 + 优先级 10 + 进度 8 + 缺料 18 + 产能 8 + 近期不良 8，封顶 100；建议按分数从高到低人工确认。',
            'boundary' => '规则化启发式排序，不替代 APS 有限产能排程；未考虑换型、设备日历、人员班次与工装约束。',
        ];
    }

    private function scheduleAction(string $status, bool $shortage, ?int $daysLeft, int $load): string
    {
        if ($status === 'draft') {
            return '先补料并完成下达，再进入排产';
        }
        if ($shortage) {
            return '先补料/调拨，缺口关闭后再开工';
        }
        if ($daysLeft !== null && $daysLeft < 0) {
            return '今日优先，必要时拆批或加班';
        }
        if ($load > 100) {
            return '与计划员确认加班、外协或顺延';
        }

        return '按当前顺序排产，关注首件确认';
    }

    /* ==================== 异常预测 ==================== */

    private function buildAnomaly(): array
    {
        $items = [];
        $scanned = 0;

        $predictive = $this->predictive->dashboard(14);
        $scanned += (int) ($predictive['summary']['equipments'] ?? 0);
        foreach ($predictive['rows'] as $row) {
            if ($row->risk === 'healthy' || $row->risk === 'unmonitored') {
                continue;
            }
            $score = match ($row->risk) {
                'critical' => 92.0,
                'warning' => 80.0,
                default => 58.0,
            };
            $evidence = [];
            if ($row->worst !== null) {
                $evidence[] = $row->worst->label . ' 最新 ' . $this->num($row->worst->latest)
                    . ($row->worst->unit ? ' ' . $row->worst->unit : '') . '（' . $row->worst->state_label . '）';
                if ($row->worst->days_to_warning !== null && $row->worst->days_to_warning <= 90) {
                    $evidence[] = $row->worst->days_to_warning === 0
                        ? '已越过警戒线'
                        : '预计 ' . $row->worst->days_to_warning . ' 天后越警戒线';
                }
            }
            if ($row->open_repair) {
                $evidence[] = '存在未闭环报修';
            }
            $items[] = [
                'category' => 'equipment',
                'category_label' => '设备',
                'subject' => $row->equipment->code . ' ' . $row->equipment->name,
                'risk_level' => match ($row->risk) {
                    'critical' => 'critical',
                    'warning' => 'high',
                    default => 'medium',
                },
                'score' => $score,
                'evidence' => $evidence ?: ['健康分 ' . $this->num($row->score)],
                'action' => $row->suggestion,
                'url' => '/mes/equipment/predictive',
            ];
        }

        $alarms = SpcAlarm::query()->where('status', 'open')->orderByDesc('created_at')->limit(10)->get();
        $scanned += $alarms->count();
        foreach ($alarms as $alarm) {
            $items[] = [
                'category' => 'quality',
                'category_label' => '质量',
                'subject' => $alarm->item_name . ' · ' . $alarm->inspection_no,
                'risk_level' => $alarm->severity === 'alarm' ? 'high' : 'medium',
                'score' => $alarm->severity === 'alarm' ? 80.0 : 68.0,
                'evidence' => [
                    '实测 ' . $this->num($alarm->value) . '，规格 ' . $this->num($alarm->lsl) . '–' . $this->num($alarm->usl),
                    $alarm->message ?: 'SPC 规则触发',
                ],
                'action' => '到 SPC 确认告警，隔离嫌疑品并复核过程参数',
                'url' => '/mes/spc',
            ];
        }

        $andon = AndonCall::query()->whereIn('status', ['open', 'acknowledged'])
            ->orderByRaw("case severity when 'critical' then 0 when 'high' then 1 when 'medium' then 2 else 3 end")
            ->limit(10)->get();
        $scanned += $andon->count();
        foreach ($andon as $call) {
            $items[] = [
                'category' => 'shopfloor',
                'category_label' => '现场',
                'subject' => $call->call_no . ' ' . $call->title,
                'risk_level' => match ($call->severity) {
                    'critical' => 'critical',
                    'high' => 'high',
                    default => 'medium',
                },
                'score' => match ($call->severity) {
                    'critical' => 88.0,
                    'high' => 74.0,
                    default => 56.0,
                },
                'evidence' => [
                    '状态 ' . (AndonCall::STATUSES[$call->status] ?? $call->status) . '，等级 ' . (AndonCall::SEVERITIES[$call->severity] ?? $call->severity),
                    '已等待 ' . max(0, (int) $call->called_at?->diffInMinutes(now())) . ' 分钟',
                ],
                'action' => $call->status === 'open' ? '立即响应安灯呼叫，超过 30 分钟会升级' : '跟进处理并关闭',
                'url' => '/mes/andon',
            ];
        }

        $orders = WorkOrder::query()->whereIn('status', ['released', 'in_progress'])
            ->with('product:id,code,name')->get();
        $scanned += $orders->count();
        foreach ($orders as $order) {
            $daysLeft = $order->plan_end ? (int) Carbon::today()->diffInDays($order->plan_end->copy()->startOfDay(), false) : null;
            $progress = (float) $order->plan_qty > 0 ? (int) round((float) $order->done_qty / (float) $order->plan_qty * 100) : 0;
            if ($daysLeft === null || $daysLeft > 3 || $progress >= 85) {
                continue;
            }
            $score = $daysLeft < 0 ? 86.0 : ($daysLeft === 0 ? 78.0 : 66.0);
            $items[] = [
                'category' => 'delivery',
                'category_label' => '交付',
                'subject' => $order->order_no . ' ' . ($order->product?->name ?? ''),
                'risk_level' => $score >= 85 ? 'critical' : ($score >= 70 ? 'high' : 'medium'),
                'score' => $score,
                'evidence' => [
                    $daysLeft < 0 ? '已超交期 ' . abs($daysLeft) . ' 天' : ($daysLeft === 0 ? '今天到期' : $daysLeft . ' 天后到期'),
                    '完成 ' . $progress . '%（' . $this->num((float) $order->done_qty) . '/' . $this->num((float) $order->plan_qty) . '）',
                ],
                'action' => '调整优先顺序或拆批，先保交期',
                'url' => '/mes/work-orders/' . $order->id,
            ];
        }

        usort($items, fn ($a, $b) => $b['score'] <=> $a['score']);
        $items = array_slice($items, 0, 15);
        foreach ($items as $i => &$item) {
            $item['rank'] = $i + 1;
        }
        unset($item);

        $counts = ['equipment' => 0, 'quality' => 0, 'shopfloor' => 0, 'delivery' => 0];
        foreach ($items as $item) {
            $counts[$item['category']]++;
        }
        $topScore = $items === [] ? 0.0 : (float) $items[0]['score'];
        $critical = count(array_filter($items, fn ($i) => $i['risk_level'] === 'critical'));
        $high = count(array_filter($items, fn ($i) => in_array($i['risk_level'], ['high', 'critical'], true)));

        return [
            'generated_at' => now()->format('Y-m-d H:i'),
            'summary' => [
                'scanned' => $scanned,
                'items' => count($items),
                'critical' => $critical,
                'high' => $high,
                'equipment' => $counts['equipment'],
                'quality' => $counts['quality'],
                'shopfloor' => $counts['shopfloor'],
                'delivery' => $counts['delivery'],
                'text' => $items === []
                    ? '本次扫描未发现需要处理的高风险项。'
                    : '扫描 ' . $scanned . ' 个对象，识别 ' . count($items) . ' 项风险，其中紧急 '
                        . $critical . ' 项、高风险 ' . $high . ' 项；设备 ' . $counts['equipment']
                        . '、质量 ' . $counts['quality'] . '、现场 ' . $counts['shopfloor'] . '、交付 ' . $counts['delivery'] . '。',
            ],
            'risk_level' => $this->riskFromScore($topScore),
            'top_score' => $topScore,
            'items' => $items,
            'method' => '设备健康分（P2-02）+ SPC 未确认告警 + 安灯未关闭呼叫 + 3 天内到期工单，按风险分排序；不自动停机、不自动改工单。',
            'boundary' => '规则化预警，不是故障诊断；设备异常需工程师复核，质量异常需质检员按规范判定。',
        ];
    }

    /* ==================== 知识问答 ==================== */

    /**
     * @return array<int, array<string, string>>
     */
    private function knowledgeSources(string $question): array
    {
        $tokens = $this->tokens($question);
        $sources = [];

        $docs = SopDocument::query()->whereNull('deleted_at')->where('status', 'active')
            ->limit(300)->get(['id', 'code', 'title', 'version', 'content']);
        foreach ($docs as $doc) {
            $score = $this->scoreText($tokens, (string) $doc->code, (string) $doc->title, (string) $doc->content);
            if ($score <= 0) {
                continue;
            }
            $sources[] = [
                'type' => 'sop',
                'type_label' => '受控 SOP',
                'title' => (string) $doc->title,
                'ref' => (string) $doc->code . ' · ' . (string) $doc->version,
                'snippet' => $this->snippet((string) $doc->content, $tokens),
                'url' => '/mes/sop/' . $doc->id,
                'score' => $score,
            ];
        }

        if ($sources !== []) {
            $top = max(array_column($sources, 'score'));
            $floor = max(3, $top * 0.5);
            $sources = array_values(array_filter($sources, fn ($s) => $s['score'] >= $floor));
        }

        if (preg_match('/WO-[0-9A-Z\-]+/i', $question, $m)) {
            $order = WorkOrder::query()->where('order_no', strtoupper($m[0]))->first();
            if ($order) {
                $sources[] = [
                    'type' => 'order',
                    'type_label' => '工单实时数据',
                    'title' => $order->order_no,
                    'ref' => '状态 ' . $this->workOrderStatus($order->status),
                    'snippet' => '计划 ' . $this->num((float) $order->plan_qty) . '，完成 ' . $this->num((float) $order->done_qty)
                        . '，交期 ' . ($order->plan_end?->format('Y-m-d') ?? '—') . '，当前状态 ' . $this->workOrderStatus($order->status) . '。',
                    'url' => '/mes/work-orders/' . $order->id,
                    'score' => 200,
                ];
            }
        }

        if (preg_match('/LOT-[0-9A-Z\-]+/i', $question, $m)) {
            $lot = Lot::query()->where('lot_no', strtoupper($m[0]))->first();
            if ($lot) {
                $sources[] = [
                    'type' => 'lot',
                    'type_label' => '批次实时数据',
                    'title' => $lot->lot_no,
                    'ref' => '来源 ' . $lot->source,
                    'snippet' => '数量 ' . $this->num((float) $lot->qty) . '，生产日期 ' . ($lot->produced_at?->format('Y-m-d') ?? '—')
                        . '，上级批次 ' . ($lot->parent_lot_no ?: '—') . '，关联工单 ' . ($lot->work_order_id ?: '—') . '。',
                    'url' => '/mes/trace/' . $lot->lot_no,
                    'score' => 200,
                ];
            }
            $drills = RecallDrill::query()->where('lot_no', strtoupper($m[0]))->latest('issued_at')->limit(3)->get();
            foreach ($drills as $drill) {
                $sources[] = [
                    'type' => 'recall',
                    'type_label' => '召回演练',
                    'title' => $drill->drill_no . ' · ' . $drill->lot_no,
                    'ref' => $drill->triggerLabel() . ' / ' . $drill->statusLabel(),
                    'snippet' => '影响批次 ' . $drill->affected_lots . '、工单 ' . $drill->affected_work_orders
                        . '、入库 ' . $drill->affected_receipts . '，数量 ' . $this->num((float) $drill->affected_qty)
                        . '；原因：' . $drill->reason,
                    'url' => '/mes/recalls/' . $drill->id,
                    'score' => 180,
                ];
            }
        }

        if (preg_match('/工单|生产|进度|交期/u', $question)) {
            $open = WorkOrder::query()->whereIn('status', ['draft', 'released', 'in_progress']);
            $sources[] = [
                'type' => 'order_summary',
                'type_label' => '工单实时汇总',
                'title' => '当前待处理工单',
                'ref' => '共 ' . (clone $open)->count() . ' 张',
                'snippet' => '草稿 ' . (clone $open)->where('status', 'draft')->count()
                    . '，已下达 ' . (clone $open)->where('status', 'released')->count()
                    . '，生产中 ' . (clone $open)->where('status', 'in_progress')->count() . '。',
                'url' => '/mes/work-orders',
                'score' => 90,
            ];
        }

        if (preg_match('/设备|保养|维修|故障|健康/u', $question)) {
            $sources[] = [
                'type' => 'equipment_summary',
                'type_label' => '设备实时汇总',
                'title' => '设备状态',
                'ref' => '共 ' . Equipment::query()->count() . ' 台',
                'snippet' => '运行 ' . Equipment::query()->where('status', 'running')->count()
                    . '，维修中 ' . Equipment::query()->where('status', 'repairing')->count()
                    . '，停机 ' . Equipment::query()->where('status', 'stopped')->count() . '。',
                'url' => '/mes/equipment',
                'score' => 90,
            ];
        }

        if (preg_match('/质检|质量|不良|良率|检验/u', $question)) {
            $total = Inspection::query()->count();
            $bad = Inspection::query()->whereIn('result', ['fail', 'ng'])->count();
            $sources[] = [
                'type' => 'quality_summary',
                'type_label' => '质量实时汇总',
                'title' => '检验记录',
                'ref' => '共 ' . $total . ' 条',
                'snippet' => '不合格 ' . $bad . ' 条，不合格率 ' . ($total > 0 ? number_format($bad / $total * 100, 1) : '0.0') . '%。',
                'url' => '/mes/inspections',
                'score' => 90,
            ];
        }

        usort($sources, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($sources, 0, 8);
    }

    private function scoreText(array $tokens, string $code, string $title, string $content): int
    {
        if ($tokens === []) {
            return 0;
        }
        $score = 0;
        foreach ($tokens as $token) {
            $score += mb_substr_count(mb_strtolower($code), $token) * 8;
            $score += mb_substr_count(mb_strtolower($title), $token) * 6;
            $score += min(6, mb_substr_count(mb_strtolower($content), $token)) * 2;
        }

        return $score;
    }

    /** @return array<int, string> */
    private function tokens(string $question): array
    {
        $text = mb_strtolower($question);
        $text = preg_replace('/[^\x{4e00}-\x{9fa5}a-z0-9\-]+/u', ' ', $text) ?? '';
        $stop = ['什么', '怎么', '如何', '多少', '是否', '请问', '一下', '系统', '可以', '需要', '这个', '那个', '我们', '以及', '还有'];
        $tokens = [];
        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $part) {
            if ($part === '' || in_array($part, $stop, true)) {
                continue;
            }
            if (mb_strlen($part) <= 6) {
                $tokens[] = $part;
            }
            $len = mb_strlen($part);
            if ($len > 2 && preg_match('/[\x{4e00}-\x{9fa5}]/u', $part)) {
                for ($i = 0; $i + 2 <= $len; $i++) {
                    $gram = mb_substr($part, $i, 2);
                    if (! in_array($gram, $stop, true)) {
                        $tokens[] = $gram;
                    }
                }
            }
        }

        return array_values(array_unique(array_filter($tokens, fn ($t) => mb_strlen($t) >= 2)));
    }

    private function snippet(string $content, array $tokens): string
    {
        $plain = trim(preg_replace('/\s+/u', ' ', strip_tags($content)) ?? '');
        if ($plain === '') {
            return '（无正文，请打开 SOP 查看附件）';
        }
        $pos = null;
        foreach ($tokens as $token) {
            $p = mb_strpos(mb_strtolower($plain), $token);
            if ($p !== false) {
                $pos = $p;
                break;
            }
        }
        $start = $pos === null ? 0 : max(0, $pos - 30);

        return ($start > 0 ? '…' : '') . mb_substr($plain, $start, 150) . (mb_strlen($plain) > $start + 150 ? '…' : '');
    }

    /* ==================== 视觉预检 ==================== */

    private function analyseImage(string $checkPath, ?string $refPath): array
    {
        [$img, $width, $height] = $this->loadImage($checkPath);
        $scaled = $this->fit($img, 480);
        $sw = imagesx($scaled);
        $sh = imagesy($scaled);

        $sum = 0.0;
        $sumSq = 0.0;
        $count = 0;
        $rSum = $gSum = $bSum = 0.0;
        $edge = 0.0;
        $edgeCount = 0;
        $prevRow = [];

        for ($y = 0; $y < $sh; $y += 2) {
            $prevLum = null;
            for ($x = 0; $x < $sw; $x += 2) {
                $rgb = imagecolorat($scaled, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $lum = 0.299 * $r + 0.587 * $g + 0.114 * $b;
                $sum += $lum;
                $sumSq += $lum * $lum;
                $count++;
                $rSum += $r;
                $gSum += $g;
                $bSum += $b;
                if ($prevLum !== null) {
                    $edge += abs($lum - $prevLum);
                    $edgeCount++;
                }
                if (isset($prevRow[$x])) {
                    $edge += abs($lum - $prevRow[$x]);
                    $edgeCount++;
                }
                $prevLum = $lum;
                $prevRow[$x] = $lum;
            }
        }

        $brightness = $count > 0 ? $sum / $count : 0;
        $variance = $count > 0 ? max(0, $sumSq / $count - $brightness * $brightness) : 0;
        $contrast = sqrt($variance);
        $sharpness = $edgeCount > 0 ? $edge / $edgeCount : 0;
        $rAvg = $count > 0 ? $rSum / $count : 0;
        $gAvg = $count > 0 ? $gSum / $count : 0;
        $bAvg = $count > 0 ? $bSum / $count : 0;
        $channels = [$rAvg, $gAvg, $bAvg];
        $cast = max($channels) - min($channels);

        $score = 100.0;
        $issues = [];
        if ($width < 640 || $height < 480) {
            $score -= 10;
            $issues[] = "分辨率偏低（{$width}×{$height}，建议 ≥640×480）";
        }
        if ($brightness < 60) {
            $score -= min(30, (60 - $brightness) * 0.8);
            $issues[] = '画面偏暗，反光/补光不足';
        } elseif ($brightness > 210) {
            $score -= min(30, ($brightness - 210) * 0.8);
            $issues[] = '画面过曝，细节可能丢失';
        }
        if ($contrast < 20) {
            $score -= 18;
            $issues[] = '对比度偏低，缺陷边界不清晰';
        }
        if ($sharpness < 6) {
            $score -= 22;
            $issues[] = '清晰度不足，可能失焦或抖动';
        }
        if ($cast > 28) {
            $score -= 8;
            $issues[] = '存在明显色偏，检查光源白平衡';
        }

        $diffPct = null;
        $maxDiff = null;
        $regions = [];
        if ($refPath !== null) {
            [$refImg] = $this->loadImage($refPath);
            [$diffPct, $regions, $maxDiff] = $this->compare($scaled, $this->fit($refImg, 480));
            if ($diffPct > 0.5 || $maxDiff > 60) {
                $score -= min(45, 8 + $diffPct * 3 + ($maxDiff > 60 ? 8 : 0));
                $issues[] = '与标准样差异 ' . number_format($diffPct, 2) . '%，最大像素差 ' . number_format($maxDiff, 0)
                    . ($regions !== [] ? '，集中在' . implode('、', array_column($regions, 'label')) : '');
            } elseif ($diffPct > 0.15) {
                $score -= 6;
                $issues[] = '与标准样轻微差异 ' . number_format($diffPct, 2) . '%，建议复核';
            }
        }

        $score = max(0, round($score, 1));
        $verdict = $score >= 80 && ($diffPct === null || ($diffPct <= 0.5 && $maxDiff <= 60))
            ? '合格（预检）'
            : ($score >= 60 ? '需复检' : '不合格（预检）');

        return [
            'score' => $score,
            'verdict' => $verdict,
            'risk_level' => $score >= 80 ? 'low' : ($score >= 60 ? 'medium' : 'high'),
            'summary' => '预检分 ' . $score . '，结论「' . $verdict . '」；'
                . ($issues === [] ? '图像质量与标准样未见明显异常。' : implode('；', $issues) . '。'),
            'issues' => $issues,
            'metrics' => [
                'width' => $width,
                'height' => $height,
                'brightness' => round($brightness, 1),
                'contrast' => round($contrast, 1),
                'sharpness' => round($sharpness, 1),
                'color_cast' => round($cast, 1),
                'diff_pct' => $diffPct === null ? null : round($diffPct, 2),
                'max_diff' => $maxDiff === null ? null : round($maxDiff, 0),
            ],
            'regions' => $regions,
        ];
    }

    /** @return array{0: float, 1: array<int, array<string, mixed>>, 2: float} */
    private function compare(\GdImage $check, \GdImage $ref): array
    {
        $w = 320;
        $h = 240;
        $a = imagecreatetruecolor($w, $h);
        $b = imagecreatetruecolor($w, $h);
        imagecopyresampled($a, $check, 0, 0, 0, 0, $w, $h, imagesx($check), imagesy($check));
        imagecopyresampled($b, $ref, 0, 0, 0, 0, $w, $h, imagesx($ref), imagesy($ref));

        $gridX = 8;
        $gridY = 6;
        $cells = array_fill(0, $gridX * $gridY, 0.0);
        $counts = array_fill(0, $gridX * $gridY, 0);
        $changed = 0;
        $pixels = 0;
        $maxDiff = 0.0;

        for ($y = 0; $y < $h; $y += 2) {
            for ($x = 0; $x < $w; $x += 2) {
                $ca = imagecolorat($a, $x, $y);
                $cb = imagecolorat($b, $x, $y);
                $la = 0.299 * (($ca >> 16) & 0xFF) + 0.587 * (($ca >> 8) & 0xFF) + 0.114 * ($ca & 0xFF);
                $lb = 0.299 * (($cb >> 16) & 0xFF) + 0.587 * (($cb >> 8) & 0xFF) + 0.114 * ($cb & 0xFF);
                $d = abs($la - $lb);
                $pixels++;
                if ($d >= 24) {
                    $changed++;
                }
                $maxDiff = max($maxDiff, $d);
                $idx = intdiv($y, intdiv($h, $gridY)) * $gridX + intdiv($x, intdiv($w, $gridX));
                $cells[$idx] += $d;
                $counts[$idx]++;
            }
        }

        $regions = [];
        foreach ($cells as $idx => $sum) {
            $avg = $counts[$idx] > 0 ? $sum / $counts[$idx] : 0;
            if ($avg < 5) {
                continue;
            }
            $label = $this->regionLabel($idx % $gridX, intdiv($idx, $gridX), $gridX, $gridY);
            if (! isset($regions[$label]) || $regions[$label]['diff'] < $avg) {
                $regions[$label] = ['label' => $label, 'diff' => round($avg, 1)];
            }
        }
        $regions = array_values($regions);
        usort($regions, fn ($x, $y) => $y['diff'] <=> $x['diff']);

        return [$pixels > 0 ? $changed / $pixels * 100 : 0.0, array_slice($regions, 0, 3), $maxDiff];
    }

    private function regionLabel(int $x, int $y, int $cols, int $rows): string
    {
        $col = $x < $cols / 3 ? '左' : ($x < $cols * 2 / 3 ? '中' : '右');
        $row = $y < $rows / 3 ? '上' : ($y < $rows * 2 / 3 ? '中' : '下');

        return $col . $row . '区域';
    }

    /** @return array{0: \GdImage, 1: int, 2: int} */
    private function loadImage(string $path): array
    {
        $info = @getimagesize($path);
        if ($info === false) {
            throw new \InvalidArgumentException('无法识别的图片文件。');
        }
        $img = @imagecreatefromstring((string) file_get_contents($path));
        if ($img === false) {
            throw new \InvalidArgumentException('图片解码失败，请使用 JPG/PNG/WEBP。');
        }

        return [$img, (int) $info[0], (int) $info[1]];
    }

    private function fit(\GdImage $img, int $maxWidth): \GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        if ($w <= $maxWidth) {
            return $img;
        }
        $nh = max(1, (int) round($h * $maxWidth / $w));

        return imagescale($img, $maxWidth, $nh);
    }

    private function extension(string $path): string
    {
        $type = @exif_imagetype($path);
        $ext = match ($type) {
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            default => 'jpg',
        };

        return $ext;
    }

    /* ==================== 公共 ==================== */

    /** @param array<string, mixed> $data */
    private function store(array $data): AiInsight
    {
        return DB::connection('mes')->transaction(function () use ($data) {
            $data['insight_no'] = $this->nextNo();
            $data['generated_at'] = now();

            return AiInsight::query()->create($data);
        });
    }

    private function nextNo(): string
    {
        $prefix = 'AI-' . now()->format('Ymd') . '-';
        $last = AiInsight::query()->where('insight_no', 'like', $prefix . '%')
            ->orderByDesc('insight_no')->value('insight_no');
        $seq = $last ? ((int) substr($last, -3)) + 1 : 1;

        return $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
    }

    private function riskFromScore(float $score): string
    {
        if ($score >= 85) {
            return 'critical';
        }
        if ($score >= 70) {
            return 'high';
        }
        if ($score >= 50) {
            return 'medium';
        }
        if ($score > 0) {
            return 'low';
        }

        return 'info';
    }

    private function workOrderStatus(string $status): string
    {
        return [
            'draft' => '草稿',
            'released' => '已下达',
            'in_progress' => '生产中',
            'completed' => '已完工',
            'cancelled' => '已取消',
        ][$status] ?? $status;
    }

    private function num(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }
}
