<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\Defect;
use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Models\InspectionResult;
use App\Modules\Mes\Models\SamplingPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 检验判定（M4-02）。
 *
 * 判定规则按项依次尝试，先命中先用：
 *   1. 实测值为空 → ng（没测就不算合格）
 *   2. 该项配了 min / max → 实测按数值比区间
 *   3. 标准值是纯数字（例如「虚焊数 0」）→ 实测必须等于该数字
 *   4. 配了 expect（合格样本值）→ 与实测做文本比对（去空格、忽略大小写）
 *   5. 以上都不适用 → 视为人工判定项，有实测值即 ok
 *
 * 整体结果：任意一项 ng → 整单 fail；否则 pass。
 */
class InspectionService
{
    public function __construct(
        private readonly ?QuarantineService $quarantines = null,
        private readonly ?SpcService $spc = null,
        private readonly ?SamplingService $sampling = null,
    ) {
    }

    /**
     * 逐项判定。
     *
     * @param  array<int, array<string, mixed>>  $items  模板项
     * @param  array<int, string>  $actuals  实测值（下标与模板项对齐）
     * @return array{rows: array<int, array<string, string>>, overall: string, ng: int, ok: int}
     */
    public function judge(array $items, array $actuals): array
    {
        $rows = [];
        $ng = 0;

        foreach ($items as $i => $item) {
            $raw = trim((string) ($actuals[$i] ?? ''));
            $verdict = $this->judgeOne($item, $raw);

            if ($verdict === 'ng') {
                $ng++;
            }

            $rows[] = [
                'name' => (string) ($item['name'] ?? ('项目 ' . ($i + 1))),
                'std' => $this->stdText($item),
                'unit' => (string) ($item['unit'] ?? ''),
                'actual' => $raw,
                'verdict' => $verdict,
            ];
        }

        return [
            'rows' => $rows,
            'overall' => $ng > 0 ? 'fail' : 'pass',
            'ng' => $ng,
            'ok' => count($items) - $ng,
        ];
    }

    /** 单项判定 */
    public function judgeOne(array $item, string $actual): string
    {
        if ($actual === '') {
            return 'ng';
        }

        $hasMin = isset($item['min']) && $item['min'] !== '' && is_numeric($item['min']);
        $hasMax = isset($item['max']) && $item['max'] !== '' && is_numeric($item['max']);

        if ($hasMin || $hasMax) {
            $num = $this->toNumber($actual);
            if ($num === null) {
                return 'ng';
            }
            if ($hasMin && $num < (float) $item['min']) {
                return 'ng';
            }
            if ($hasMax && $num > (float) $item['max']) {
                return 'ng';
            }

            return 'ok';
        }

        $std = trim((string) ($item['std'] ?? ''));
        if (is_numeric($std)) {
            $num = $this->toNumber($actual);

            return ($num !== null && abs($num - (float) $std) < 0.000001) ? 'ok' : 'ng';
        }

        $expect = trim((string) ($item['expect'] ?? ''));
        if ($expect !== '') {
            return $this->normalize($actual) === $this->normalize($expect) ? 'ok' : 'ng';
        }

        // 没有可自动判定的标准：记录实测值，按人工判定为合格
        return 'ok';
    }

    /**
     * 提交检验结果：写明细 + 定整体结果；判不合格时自动登记一条不良，把"检验 → 不良 → 返工"连起来。
     *
     * AQL 抽样（P1-04）：有抽样方案时，按「抽 n 件发现 d 件不良」与 Ac/Re 判定整批；
     * 项目实测结论与抽样结论任一不合格，整单判不合格。
     *
     * 自动不良的数量记 max(1, 样本不良数)，cause 里带检验单号，避免同一张单反复重检时重复登记；
     * 真实数量由质检员到不良记录页按实际修正（演示主链路就是这么走的）。
     *
     * @param  array<int, string>  $actuals
     * @return array{overall: string, ng: int, ok: int, defect_no: string|null, sampling: array<string, mixed>|null}
     */
    public function submit(Inspection $inspection, array $actuals, ?int $inspectorId, ?int $sampleDefects = null): array
    {
        if ($inspection->type === 'OQC' && $inspection->release_status === 'released') {
            throw ValidationException::withMessages(['inspection' => '这张 OQC 已放行，不能再改检验结果。']);
        }

        $items = (array) ($inspection->template?->items ?? []);
        $verdict = $this->judge($items, $actuals);
        $autoDefect = null;
        $autoQuarantine = null;

        $sampler = $this->sampling ?? app(SamplingService::class);
        $samplingContext = $sampler->context($inspection);
        $plan = $samplingContext['plan'] ?? null;
        $defects = $plan ? max(0, (int) ($sampleDefects ?? 0)) : null;
        $samplingVerdict = $plan instanceof SamplingPlan
            ? $sampler->judge((int) $defects, $plan)
            : null;

        $overall = ($verdict['overall'] === 'fail' || $samplingVerdict === 'fail') ? 'fail' : 'pass';

        DB::connection('mes')->transaction(function () use ($inspection, $verdict, $items, $inspectorId, $overall, $samplingContext, $defects, $samplingVerdict, &$autoDefect, &$autoQuarantine) {
            InspectionResult::query()->where('inspection_id', $inspection->id)->delete();

            foreach ($verdict['rows'] as $row) {
                InspectionResult::query()->create([
                    'inspection_id' => $inspection->id,
                    'item_name' => $row['name'],
                    'std_value' => $row['std'],
                    'actual_value' => $row['actual'],
                    'verdict' => $row['verdict'],
                ]);
            }

            $inspection->update([
                'result' => $overall,
                'inspector_id' => $inspectorId,
                'submitted_by' => $inspection->type === 'OQC' ? $inspectorId : $inspection->submitted_by,
                'release_status' => $inspection->type === 'OQC'
                    ? ($overall === 'pass' ? 'submitted' : 'blocked')
                    : $inspection->release_status,
                'inspected_at' => now(),
                'sampling_aql' => $samplingContext['aql'] ?? null,
                'lot_qty' => $samplingContext['lot_qty'] ?? null,
                'sample_size' => $samplingContext['sample_size'] ?? null,
                'accept_no' => $samplingContext['accept_no'] ?? null,
                'reject_no' => $samplingContext['reject_no'] ?? null,
                'sample_defects' => $defects,
            ]);

            // SPC 超限告警（P0-03）：规格超差必报，过程失控按历史 3σ 判定
            $this->spc?->recordAlarms($inspection, $items, $verdict['rows']);

            if ($overall !== 'fail' || ! $inspection->work_order_id) {
                return;
            }

            $cause = '检验不合格自动登记 · ' . $inspection->inspection_no;
            $exists = Defect::query()
                ->where('work_order_id', $inspection->work_order_id)
                ->where('cause', $cause)
                ->exists();

            if ($exists) {
                return;
            }

            $defect = Defect::query()->create([
                'work_order_id' => $inspection->work_order_id,
                'operation_id' => $inspection->operation_id,
                'defect_code' => 'FUNC-FAIL',
                'qty' => $defects !== null && $defects > 0 ? $defects : 1,
                'cause' => $cause,
                'status' => 'open',
            ]);

            // 判定不合格 → 自动进隔离区（P0-02），等 MRB 评审后再处置
            $quarantine = $this->quarantines?->openForDefect($defect, 'inspection', (int) $inspection->id, $inspectorId);
            $autoQuarantine = $quarantine?->quarantine_no;

            $autoDefect = '#'.$defect->id;
        });

        return [
            'overall' => $overall,
            'ng' => $verdict['ng'],
            'ok' => $verdict['ok'],
            'defect_no' => $autoDefect,
            'quarantine_no' => $autoQuarantine,
            'sampling' => $samplingContext === null ? null : [
                'aql' => $samplingContext['aql'],
                'lot_qty' => $samplingContext['lot_qty'],
                'sample_size' => $samplingContext['sample_size'],
                'accept_no' => $samplingContext['accept_no'],
                'reject_no' => $samplingContext['reject_no'],
                'defects' => $defects,
                'verdict' => $samplingVerdict,
            ],
        ];
    }

    /**
     * OQC 复核放行（Sprint 1 / P0）。
     *
     * 检验员只提交；QE 复核后放行。放行人与提交人必须是不同账号，
     * 且只有 result=pass 的 OQC 单可以放行。
     */
    public function release(Inspection $inspection, ?int $releasedBy, ?string $remark = null): Inspection
    {
        if ($inspection->type !== 'OQC') {
            throw ValidationException::withMessages(['inspection' => '只有 OQC 检验单需要放行。']);
        }
        if ($inspection->result !== 'pass') {
            throw ValidationException::withMessages(['inspection' => '检验结果不是合格，不能放行。']);
        }
        if ($releasedBy === null) {
            throw ValidationException::withMessages(['released_by' => '无法识别当前操作人，不能放行。']);
        }
        if ((int) $inspection->submitted_by === (int) $releasedBy) {
            throw ValidationException::withMessages(['released_by' => '提交人不能放行自己提交的 OQC。']);
        }
        if ($inspection->release_status === 'released') {
            throw ValidationException::withMessages(['inspection' => '这张 OQC 已经放行，不能重复放行。']);
        }

        $inspection->update([
            'release_status' => 'released',
            'released_by' => $releasedBy,
            'released_at' => now(),
            'release_remark' => $remark,
        ]);

        return $inspection->fresh();
    }

    /** 模板项的"标准"展示文本：区间优先。 */
    public function stdText(array $item): string
    {
        $min = $item['min'] ?? null;
        $max = $item['max'] ?? null;
        $hasMin = $min !== null && $min !== '' && is_numeric($min);
        $hasMax = $max !== null && $max !== '' && is_numeric($max);

        if ($hasMin && $hasMax) {
            return "{$min} ~ {$max}";
        }
        if ($hasMin) {
            return "≥ {$min}";
        }
        if ($hasMax) {
            return "≤ {$max}";
        }

        return trim((string) ($item['std'] ?? '')) ?: '—';
    }

    /** QC-2026-0001 格式，按年自增 */
    public function nextInspectionNo(): string
    {
        $prefix = 'QC-' . now()->format('Y') . '-';
        $last = Inspection::query()
            ->where('inspection_no', 'like', $prefix . '%')
            ->orderByDesc('inspection_no')
            ->value('inspection_no');

        $tail = $last ? (int) substr((string) $last, -4) : 0;

        return $prefix . str_pad((string) ($tail + 1), 4, '0', STR_PAD_LEFT);
    }

    private function toNumber(string $value): ?float
    {
        $clean = str_replace([',', '，', ' '], '', $value);

        return is_numeric($clean) ? (float) $clean : null;
    }

    private function normalize(string $value): string
    {
        return mb_strtolower(preg_replace('/\s+/u', '', $value) ?? $value);
    }
}
