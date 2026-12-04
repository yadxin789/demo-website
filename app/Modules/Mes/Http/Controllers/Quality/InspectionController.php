<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers\Quality;

use App\Modules\Mes\Http\Controllers\Controller;
use App\Modules\Mes\Models\AuditLog;
use App\Modules\Mes\Models\Defect;
use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Models\InspectionTemplate;
use App\Modules\Mes\Models\WorkOrder;
use App\Modules\Mes\Services\CompletionService;
use App\Modules\Mes\Services\DataScope;
use App\Modules\Mes\Services\InspectionService;
use App\Modules\Mes\Services\OrgScope;
use App\Modules\Mes\Services\SamplingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * 检验单（M4-03 / M4-04）。
 *
 * index  ：IQC / IPQC / OQC 分类 + 结果筛选，KPI 显示待检、今日已检、不合格。
 * show   ：按模板逐项录入实测值；有抽样方案的模板同时展示 n / Ac / Re 并录入样本不良数。
 * submit ：跑 InspectionService::submit，写明细、抽样结论并定 overall。
 */
class InspectionController extends Controller
{
    public function __construct(
        private readonly InspectionService $service,
        private readonly SamplingService $sampling,
        private readonly OrgScope $scope,
        private readonly DataScope $dataScope,
        private readonly CompletionService $completion,
    ) {
    }

    public function index(Request $request): View
    {
        $type = (string) $request->query('type', '');
        $result = (string) $request->query('result', '');
        $q = trim((string) $request->query('q', ''));

        $base = $this->scope->applyInspections(Inspection::query());

        $inspections = (clone $base)
            ->with(['workOrder.product:id,code,name', 'template:id,code,name,type', 'inspector:id,name', 'results'])
            ->when($type !== '', fn ($b) => $b->where('type', $type))
            ->when($result === 'pending', fn ($b) => $b->whereNull('result'))
            ->when(in_array($result, ['pass', 'fail'], true), fn ($b) => $b->where('result', $result))
            ->when($q !== '', function ($b) use ($q) {
                $b->where(function ($inner) use ($q) {
                    $inner->where('inspection_no', 'like', "%{$q}%")
                        ->orWhereHas('workOrder', fn ($w) => $w->where('order_no', 'like', "%{$q}%"));
                });
            })
            ->orderByRaw('result is null desc')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('mes::quality.inspections.index', [
            'inspections' => $inspections,
            'type' => $type,
            'result' => $result,
            'q' => $q,
            'stat' => [
                'pending' => (clone $base)->whereNull('result')->count(),
                'today' => (clone $base)->whereDate('inspected_at', now()->toDateString())->count(),
                'fail' => (clone $base)->where('result', 'fail')->count(),
                'pass' => (clone $base)->where('result', 'pass')->count(),
                'defects' => Defect::query()->where('status', 'open')->count(),
            ],
            'orgLabel' => $this->scope->label(),
            'orgScoped' => $this->scope->hasScope(),
        ]);
    }

    /**
     * 开 OQC 检验单：OQC 检验员在工单详情发起，沿用当前启用的 OQC 模板。
     * 批次级：一张工单可分多批完工，每批一张 OQC；同一批次不能重复开单。
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'work_order_id' => ['required', 'integer', Rule::exists('mes.work_orders', 'id')],
            'template_id' => ['nullable', 'integer', Rule::exists('mes.inspection_templates', 'id')],
            'lot_no' => ['nullable', 'string', 'max:64'],
        ], [], ['work_order_id' => '工单', 'template_id' => '检验模板', 'lot_no' => '批次号']);

        $order = WorkOrder::query()->findOrFail($data['work_order_id']);
        $this->dataScope->assertWorkOrder($order);

        $lotNo = trim((string) ($data['lot_no'] ?? '')) ?: $this->completion->nextLotNo();

        if (Inspection::query()->where('lot_no', $lotNo)->where('type', 'OQC')->exists()) {
            return back()->withErrors(['inspection' => "批次 {$lotNo} 已经开过 OQC 检验单，不能重复使用批次号。"]);
        }

        $template = isset($data['template_id'])
            ? InspectionTemplate::query()->whereKey($data['template_id'])->where('type', 'OQC')->where('is_active', true)->first()
            : InspectionTemplate::query()->where('type', 'OQC')->where('is_active', true)->orderBy('id')->first();

        if (! $template) {
            return back()->withErrors(['inspection' => '没有启用的 OQC 检验模板，先在检验模板页配置。']);
        }

        $inspection = Inspection::query()->create([
            'inspection_no' => $this->service->nextInspectionNo(),
            'work_order_id' => $order->id,
            'template_id' => $template->id,
            'type' => 'OQC',
            'lot_no' => $lotNo,
            'result' => null,
        ]);

        AuditLog::record('inspection.create', "创建 OQC 检验单：{$inspection->inspection_no}（批次 {$lotNo}）", [
            'inspection_id' => $inspection->id,
            'work_order_id' => $order->id,
            'template_id' => $template->id,
            'lot_no' => $lotNo,
        ]);

        return redirect()->route('mes.quality.inspections.show', $inspection)
            ->with('status', "已开 OQC 检验单 {$inspection->inspection_no}（批次 {$lotNo}），按模板录入实测值后提交。");
    }

    public function show(Inspection $inspection): View
    {
        $this->dataScope->assertInspection($inspection);

        $inspection->load([
            'workOrder.product:id,code,name,unit',
            'operation:id,op_no,op_name',
            'template:id,code,name,type,items',
            'inspector:id,name',
            'releasedBy:id,name',
            'results',
        ]);

        // 已判定过的单：把上次实测值填回表单，方便重检时改一两项
        $previous = [];
        foreach ($inspection->results as $r) {
            $previous[$r->item_name] = (string) $r->actual_value;
        }

        return view('mes::quality.inspections.show', [
            'inspection' => $inspection,
            'service' => $this->service,
            'previous' => $previous,
            'items' => (array) ($inspection->template?->items ?? []),
            'sampling' => $this->sampling->context($inspection),
        ]);
    }

    public function submit(Request $request, Inspection $inspection): RedirectResponse
    {
        $this->dataScope->assertInspection($inspection);

        $actuals = [];
        foreach ((array) $request->input('actual', []) as $idx => $value) {
            $actuals[(int) $idx] = (string) $value;
        }

        $data = $request->validate([
            'sample_defects' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ], [], ['sample_defects' => '样本不良数']);

        $context = $this->sampling->context($inspection);
        $defects = $data['sample_defects'] ?? null;

        if ($context && $context['sample_size'] && $defects !== null && $defects > $context['sample_size']) {
            throw ValidationException::withMessages([
                'sample_defects' => "样本不良数不能超过样本量 {$context['sample_size']} 件。",
            ]);
        }

        $result = $this->service->submit($inspection, $actuals, (int) auth('mes')->id(), $defects === null ? null : (int) $defects);

        $quarantineNo = $result['quarantine_no'] ?? null;

        if ($result['overall'] === 'pass') {
            $msg = "检验单 {$inspection->inspection_no} 判定合格（{$result['ok']} 项全过）。";
        } else {
            $reason = $result['ng'] > 0 ? "{$result['ng']} 项超差" : '抽样不良数超过接收数';
            $msg = "检验单 {$inspection->inspection_no} 判定不合格：{$reason}，已自动登记不良 {$result['defect_no']}"
                . ($quarantineNo ? "，并开隔离单 {$quarantineNo}" : '')
                . '（到隔离区走 MRB 评审定处置）。';
        }

        $sample = $result['sampling'] ?? null;
        if ($sample && $sample['sample_size']) {
            $msg .= " 抽样 AQL {$sample['aql']}：批量 {$sample['lot_qty']}，抽 {$sample['sample_size']} 件，发现 {$sample['defects']} 件不良"
                . "（Ac {$sample['accept_no']} / Re {$sample['reject_no']}）"
                . ($sample['verdict'] === 'pass' ? '，整批接收。' : '，整批拒收。');
        }

        AuditLog::record(AuditLog::ACTION_INSPECTION_SUBMIT, "检验提交：{$inspection->inspection_no} / {$result['overall']}", [
            'inspection_id' => $inspection->id,
            'overall' => $result['overall'],
            'ok' => $result['ok'],
            'ng' => $result['ng'],
            'defect_no' => $result['defect_no'] ?? null,
            'quarantine_no' => $result['quarantine_no'] ?? null,
        ]);

        return redirect()
            ->route('mes.quality.inspections.show', $inspection)
            ->with($result['overall'] === 'pass' ? 'status' : 'error', $msg);
    }

    /** OQC 复核放行：检验员提交，QE 放行 */
    public function release(Request $request, Inspection $inspection): RedirectResponse
    {
        $this->dataScope->assertInspection($inspection);

        $data = $request->validate([
            'release_remark' => ['nullable', 'string', 'max:255'],
        ], [], ['release_remark' => '放行备注']);

        $this->service->release($inspection, (int) auth('mes')->id(), $data['release_remark'] ?? null);

        AuditLog::record('inspection.release', "OQC 放行：{$inspection->inspection_no}", [
            'inspection_id' => $inspection->id,
            'work_order_id' => $inspection->work_order_id,
            'released_by' => (int) auth('mes')->id(),
        ]);

        return redirect()
            ->route('mes.quality.inspections.show', $inspection)
            ->with('status', "OQC {$inspection->inspection_no} 已复核放行，工单可以入库。");
    }
}
