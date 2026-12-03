<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers\Quality;

use App\Modules\Mes\Http\Controllers\Controller;
use App\Modules\Mes\Models\SamplingPlan;
use App\Modules\Mes\Services\SamplingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * AQL 抽样方案（MES P1-04）。
 *
 * index      ：方案 KPI + 按「批量 / AQL / 不良数」检索 + 方案表。
 * store      ：新增方案（批量段、n、Ac/Re、AQL）。
 * update     ：修改方案。
 * toggle     ：启用 / 停用。
 */
class SamplingController extends Controller
{
    public function __construct(private readonly SamplingService $sampling)
    {
    }

    public function index(Request $request): View
    {
        $aql = $request->filled('aql') ? (float) $request->input('aql') : null;
        $lot = $request->filled('lot') ? (int) $request->input('lot') : null;
        $defects = $request->filled('defects') ? (int) $request->input('defects') : null;

        $plan = $aql && $lot ? $this->sampling->resolve((float) $lot, $aql) : null;
        $verdict = $plan && $defects !== null && $defects >= 0
            ? $this->sampling->judge($defects, $plan)
            : null;

        $plans = SamplingPlan::query()
            ->when($aql, fn ($q) => $q->where('aql', $aql))
            ->orderBy('aql')
            ->orderBy('lot_min')
            ->paginate(30)
            ->withQueryString();

        $edit = null;
        if ($request->filled('edit')) {
            $edit = SamplingPlan::query()->findOrFail((int) $request->input('edit'));
        }

        $defaults = [
            'aql' => $aql ?: 1.0,
            'lot_min' => $lot ? max(1, $lot - 10) : 1,
            'lot_max' => $lot ? $lot + 10 : null,
            'sample_size' => 13,
            'accept_no' => 0,
            'reject_no' => 1,
        ];

        return view('mes::quality.sampling.index', [
            'stat' => $this->sampling->stats(),
            'plans' => $plans,
            'aql' => $aql,
            'lot' => $lot,
            'defects' => $defects,
            'plan' => $plan,
            'verdict' => $verdict,
            'aqlOptions' => SamplingPlan::query()
                ->where('is_active', true)
                ->select('aql')
                ->distinct()
                ->orderBy('aql')
                ->pluck('aql'),
            'edit' => $edit,
            'defaults' => $defaults,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['source'] = 'manual';
        $data['is_active'] = true;

        SamplingPlan::query()->create($data);

        return redirect()->route('mes.quality.sampling.index')
            ->with('status', "抽样方案 {$data['code']} 已创建：{$data['lot_min']}–" . ($data['lot_max'] ?? '以上') . " 件，抽 {$data['sample_size']} 件，Ac {$data['accept_no']} / Re {$data['reject_no']}。");
    }

    public function update(Request $request, SamplingPlan $plan): RedirectResponse
    {
        $data = $this->validated($request, $plan);
        $plan->update($data);

        return redirect()->route('mes.quality.sampling.index', ['aql' => $plan->aql])
            ->with('status', "抽样方案 {$plan->code} 已更新。");
    }

    public function toggle(SamplingPlan $plan): RedirectResponse
    {
        $plan->update(['is_active' => ! $plan->is_active]);

        return redirect()->route('mes.quality.sampling.index', ['aql' => $plan->aql])
            ->with('status', "抽样方案 {$plan->code} 已" . ($plan->is_active ? '启用' : '停用') . '。');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?SamplingPlan $plan = null): array
    {
        $request->validate([
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9][A-Z0-9-]{2,31}$/'],
            'name' => ['required', 'string', 'max:64'],
            'standard' => ['nullable', 'string', 'max:64'],
            'inspection_level' => ['nullable', 'in:I,II,III,S-1,S-2,S-3,S-4'],
            'aql' => ['required', 'numeric', 'min:0.01', 'max:10'],
            'lot_min' => ['required', 'integer', 'min:1'],
            'lot_max' => ['nullable', 'integer', 'min:1'],
            'sample_size' => ['required', 'integer', 'min:1', 'max:5000'],
            'accept_no' => ['required', 'integer', 'min:0'],
            'reject_no' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:120'],
        ], [], [
            'code' => '方案编码',
            'name' => '方案名称',
            'aql' => 'AQL',
            'lot_min' => '批量下限',
            'lot_max' => '批量上限',
            'sample_size' => '样本量',
            'accept_no' => '接收数',
            'reject_no' => '拒收数',
        ]);

        $min = (int) $request->input('lot_min');
        $max = $request->filled('lot_max') ? (int) $request->input('lot_max') : null;

        if ($max !== null && $max < $min) {
            throw ValidationException::withMessages(['lot_max' => '批量上限不能小于下限。']);
        }

        if ((int) $request->input('reject_no') <= (int) $request->input('accept_no')) {
            throw ValidationException::withMessages(['reject_no' => '拒收数必须大于接收数。']);
        }

        $exists = SamplingPlan::query()
            ->where('code', $request->input('code'))
            ->when($plan, fn ($q) => $q->where('id', '!=', $plan->id))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['code' => '这个方案编码已经被占用了。']);
        }

        $conflict = $this->sampling->overlap((float) $request->input('aql'), $min, $max, $plan?->id);
        if ($conflict) {
            throw ValidationException::withMessages([
                'lot_min' => "批量段与 {$conflict->code}（{$conflict->lotRange()}）重叠了，同一 AQL 下不能有两段覆盖同一批量。",
            ]);
        }

        return [
            'code' => strtoupper(trim((string) $request->input('code'))),
            'name' => trim((string) $request->input('name')),
            'standard' => trim((string) ($request->input('standard') ?: 'GB/T 2828.1-2012')),
            'inspection_level' => (string) ($request->input('inspection_level') ?: 'II'),
            'aql' => (float) $request->input('aql'),
            'lot_min' => $min,
            'lot_max' => $max,
            'sample_size' => (int) $request->input('sample_size'),
            'accept_no' => (int) $request->input('accept_no'),
            'reject_no' => (int) $request->input('reject_no'),
            'note' => trim((string) $request->input('note')) ?: null,
        ];
    }
}
