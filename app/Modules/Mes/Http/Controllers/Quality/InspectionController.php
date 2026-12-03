<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers\Quality;

use App\Modules\Mes\Http\Controllers\Controller;
use App\Modules\Mes\Models\AuditLog;
use App\Modules\Mes\Models\Defect;
use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Services\InspectionService;
use App\Modules\Mes\Services\OrgScope;
use App\Modules\Mes\Services\SamplingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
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

    public function show(Inspection $inspection): View
    {
        $inspection->load([
            'workOrder.product:id,code,name,unit',
            'operation:id,op_no,op_name',
            'template:id,code,name,type,items',
            'inspector:id,name',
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
}
