<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers;

use App\Modules\Mes\Http\Requests\ProductionReportRequest;
use App\Modules\Mes\Models\AuditLog;
use App\Modules\Mes\Models\ProductionReport;
use App\Modules\Mes\Models\Shift;
use App\Modules\Mes\Models\WorkOrderOperation;
use App\Modules\Mes\Services\MesScanService;
use App\Modules\Mes\Services\ReportService;
use App\Modules\Mes\Services\ShiftService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 我的任务（M3-07）：操作工视角。
 *
 * 只列已下达、未完成的工序：
 *   - 普通账号 → 只看派给自己的
 *   - admin 账号 → 看全车间（演示时只用一个 admin 账号，否则页面是空的），页头会注明视角
 * 点「去报工」进独立的移动优先报工页，提交后回到本页。
 */
class MyTaskController extends Controller
{
    public function __construct(
        private readonly MesScanService $scan,
        private readonly ReportService $reporter,
    ) {
    }

    public function index(Request $request): View
    {
        $user = auth('mes')->user();
        $isAdmin = $user->hasRole('admin');
        $onlyMine = $request->boolean('mine') || ! $isAdmin;

        $base = WorkOrderOperation::query()
            ->when($onlyMine, fn ($q) => $q->where('assignee_id', $user->id))
            ->whereHas('workOrder', fn ($q) => $q->whereIn('status', ['released', 'in_progress']));

        // 扫码带入：扫工单号/批次号 → 只看这张工单的待做工序
        $scanCode = trim((string) $request->query('scan', ''));
        $scanHit = null;
        if ($scanCode !== '') {
            $scanHit = $this->scan->resolveAndRecord($scanCode, 'lookup', $user->id);
            if ($scanHit['ok'] && $scanHit['code_type'] === 'work_order') {
                $base->where('work_order_id', $scanHit['ref_id']);
            } elseif ($scanHit['ok'] && $scanHit['code_type'] === 'lot' && ! empty($scanHit['payload']['work_order_id'])) {
                $base->where('work_order_id', $scanHit['payload']['work_order_id']);
            }
        }

        $ops = (clone $base)
            ->with(['workOrder.product:id,code,name,unit', 'workCenter:id,code,name'])
            ->orderByRaw("case status when 'in_progress' then 0 else 1 end")
            ->orderBy('work_order_id')
            ->orderBy('op_no')
            ->paginate(20)
            ->withQueryString();

        $todayReports = ProductionReport::query()
            ->where('user_id', $user->id)
            ->whereDate('reported_at', now()->toDateString());

        $stat = [
            'waiting' => (clone $base)->where('status', 'dispatched')->count(),
            'running' => (clone $base)->where('status', 'in_progress')->count(),
            'today_count' => (clone $todayReports)->count(),
            'today_ok' => (float) (clone $todayReports)->sum('ok_qty'),
        ];

        return view('mes::my-tasks.index', [
            'ops' => $ops,
            'stat' => $stat,
            'isAdmin' => $isAdmin,
            'onlyMine' => $onlyMine,
            'me' => $user,
            'scanCode' => $scanCode,
            'scanHit' => $scanHit,
        ]);
    }

    /** 单工序报工页（手机优先） */
    public function report(WorkOrderOperation $operation): View
    {
        $operation->load(['workOrder.product:id,code,name,unit', 'workCenter:id,code,name']);

        $user = auth('mes')->user();
        if (! $user->hasRole('admin') && (int) $operation->assignee_id !== (int) $user->id) {
            abort(403, '这道工序不是派给你的。');
        }

        return view('mes::my-tasks.report', [
            'op' => $operation,
            'order' => $operation->workOrder,
            'remain' => max(0, (float) $operation->plan_qty - (float) $operation->done_qty),
            'shifts' => Shift::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'currentShiftId' => app(ShiftService::class)->currentShift()?->id,
            'recent' => $operation->reports()->latest('reported_at')->limit(5)->get(),
        ]);
    }

    /**
     * 移动端 JSON 报工入口（P1-09）。
     *
     * 与网页表单报工共用 ReportService，额外接收 client_ref：
     *   同一 client_ref 重放 → 返回首次结果，不重复累加工序数量；
     *   client_ref 被别的工序/账号占用 → 409。
     * 前端断网时把请求体存 localStorage，联网后自动重放。
     */
    public function submitReport(ProductionReportRequest $request, WorkOrderOperation $operation): JsonResponse
    {
        $operation->loadMissing('workOrder');
        $user = auth('mes')->user();

        if (! $user->hasRole('admin') && (int) $operation->assignee_id !== (int) $user->id) {
            return response()->json([
                'ok' => false,
                'error' => ['code' => 'not_assigned', 'message' => '这道工序不是派给你的。'],
            ], 403);
        }

        $data = $request->validated();
        $clientRef = $data['client_ref'] ?? null;

        if ($clientRef !== null) {
            $existing = ProductionReport::query()->where('client_ref', $clientRef)->first();
            if ($existing !== null) {
                if ((int) $existing->operation_id !== (int) $operation->id
                    || (int) $existing->user_id !== (int) $user->id) {
                    return response()->json([
                        'ok' => false,
                        'error' => [
                            'code' => 'client_ref_conflict',
                            'message' => '这个离线报工标识已被另一笔报工占用，请刷新后重新提交。',
                        ],
                    ], 409);
                }

                return $this->reportResponse($operation, $existing, true);
            }
        }

        try {
            $report = $this->reporter->create($operation, $data, $user->id);
        } catch (QueryException $e) {
            // 并发同步撞上唯一索引：若同键已落库，按幂等回放处理
            if ($clientRef !== null) {
                $existing = ProductionReport::query()->where('client_ref', $clientRef)->first();
                if ($existing !== null && (int) $existing->operation_id === (int) $operation->id
                    && (int) $existing->user_id === (int) $user->id) {
                    return $this->reportResponse($operation, $existing, true);
                }
            }

            throw $e;
        }

        AuditLog::record(AuditLog::ACTION_PRODUCTION_REPORT, "移动报工：{$operation->workOrder->order_no} / {$operation->op_no}", [
            'work_order_id' => $operation->work_order_id,
            'operation_id' => $operation->id,
            'ok_qty' => (float) $report->ok_qty,
            'defect_qty' => (float) $report->defect_qty,
            'minutes' => (int) $report->minutes,
            'client_ref' => $clientRef,
            'channel' => 'mobile',
        ]);

        return $this->reportResponse($operation, $report, false);
    }

    private function reportResponse(WorkOrderOperation $operation, ProductionReport $report, bool $duplicate): JsonResponse
    {
        $operation->refresh();
        $order = $operation->workOrder()->firstOrFail();

        $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');

        $message = $duplicate
            ? sprintf('这笔移动报工已入账（合格 %s，不良 %s），本次为重复同步，未重复累加。', $fmt($report->ok_qty), $fmt($report->defect_qty))
            : sprintf(
                '工序 %s %s 已报工：合格 %s，不良 %s，工时 %s 分钟。工单完成 %s / %s。',
                $operation->op_no,
                $operation->op_name,
                $fmt($report->ok_qty),
                $fmt($report->defect_qty),
                $report->minutes,
                $fmt($order->done_qty),
                $fmt($order->plan_qty)
            );

        return response()->json([
            'ok' => true,
            'duplicate' => $duplicate,
            'message' => $message,
            'report' => [
                'id' => $report->id,
                'ok_qty' => (float) $report->ok_qty,
                'defect_qty' => (float) $report->defect_qty,
                'minutes' => (int) $report->minutes,
                'client_ref' => $report->client_ref,
                'reported_at' => $report->reported_at?->toIso8601String(),
            ],
            'operation' => [
                'id' => $operation->id,
                'op_no' => $operation->op_no,
                'op_name' => $operation->op_name,
                'done_qty' => (float) $operation->done_qty,
                'plan_qty' => (float) $operation->plan_qty,
                'status' => $operation->status,
            ],
            'order' => [
                'id' => $order->id,
                'order_no' => $order->order_no,
                'done_qty' => (float) $order->done_qty,
                'plan_qty' => (float) $order->plan_qty,
                'status' => $order->status,
            ],
            'redirect_url' => route('mes.my-tasks.index'),
        ], $duplicate ? 200 : 201);
    }
}
