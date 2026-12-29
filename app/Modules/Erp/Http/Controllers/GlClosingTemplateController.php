<?php

declare(strict_types=1);

namespace App\Modules\Erp\Http\Controllers;

use App\Modules\Erp\Models\Finance\GlAccount;
use App\Modules\Erp\Models\Finance\GlClosingTemplate;
use App\Modules\Erp\Models\Finance\GlClosingTemplateLine;
use App\Modules\Erp\Models\Finance\GlPeriod;
use App\Modules\Erp\Services\GlClosingTemplateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 期末结转模板：维护月结自动结转规则，并按期间预览/执行。
 *
 * 演示站里常见的"折旧、摊销、坏账准备、附加税计提"都不是业务单据能自动带来的，
 * 但每月都得做，所以做成模板；执行后生成一张 posted 凭证，可在凭证中心与凭证详情追溯。
 */
class GlClosingTemplateController extends Controller
{
    public function __construct(protected GlClosingTemplateService $templates)
    {
    }

    public function index(Request $request)
    {
        $templates = GlClosingTemplate::with('lines')->orderBy('code')->get();
        $periods = GlPeriod::orderByDesc('period_code')->get();

        $periodCode = $request->period ?: $periods->first()?->period_code;
        $period = $periodCode ? $periods->firstWhere('period_code', $periodCode) : null;

        $preview = $period ? $this->templates->previewPeriod($period) : [];
        $accounts = GlAccount::where('is_active', true)->orderBy('account_code')->get();

        return view('erp::finance.gl.closing-templates', compact(
            'templates', 'periods', 'period', 'preview', 'accounts'
        ));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:erp.gl_closing_templates,code'],
            'name' => ['required', 'string', 'max:100'],
            'frequency' => ['required', 'in:monthly,quarterly,yearly'],
            'remark' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.debit_account' => ['required', 'string', 'max:32'],
            'lines.*.credit_account' => ['required', 'string', 'max:32'],
            'lines.*.basis' => ['required', 'in:fixed,balance_rate,period_rate'],
            'lines.*.source_account' => ['nullable', 'string', 'max:32'],
            'lines.*.rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.fixed_amount' => ['nullable', 'numeric', 'min:0'],
            'lines.*.summary' => ['nullable', 'string', 'max:200'],
        ]);

        DB::connection('erp')->transaction(function () use ($data) {
            $template = GlClosingTemplate::create([
                'code' => $data['code'],
                'name' => $data['name'],
                'frequency' => $data['frequency'],
                'remark' => $data['remark'] ?? null,
                'is_active' => true,
                'created_by' => auth()->id(),
            ]);

            $this->syncLines($template, $data['lines']);
        });

        return back()->with('success', '结转模板已创建：' . $data['name']);
    }

    public function update(Request $request, GlClosingTemplate $template)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'frequency' => ['required', 'in:monthly,quarterly,yearly'],
            'remark' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.debit_account' => ['required', 'string', 'max:32'],
            'lines.*.credit_account' => ['required', 'string', 'max:32'],
            'lines.*.basis' => ['required', 'in:fixed,balance_rate,period_rate'],
            'lines.*.source_account' => ['nullable', 'string', 'max:32'],
            'lines.*.rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.fixed_amount' => ['nullable', 'numeric', 'min:0'],
            'lines.*.summary' => ['nullable', 'string', 'max:200'],
        ]);

        DB::connection('erp')->transaction(function () use ($data, $template) {
            $template->update([
                'name' => $data['name'],
                'frequency' => $data['frequency'],
                'remark' => $data['remark'] ?? null,
            ]);

            GlClosingTemplateLine::where('template_id', $template->id)->delete();
            $this->syncLines($template, $data['lines']);
        });

        return back()->with('success', '结转模板已更新：' . $data['name']);
    }

    public function toggle(GlClosingTemplate $template)
    {
        $template->update(['is_active' => ! $template->is_active]);

        return back()->with('success', sprintf('模板「%s」已%s。', $template->name, $template->is_active ? '启用' : '停用'));
    }

    /** 执行单个模板（针对所选期间） */
    public function run(Request $request, GlClosingTemplate $template)
    {
        $period = $this->period($request);
        if (! $period) {
            return back()->with('error', '请先选择会计期间。');
        }

        try {
            $voucher = $this->templates->run($period, $template);
        } catch (\DomainException $e) {
            return back()->with('error', '执行失败：' . $e->getMessage());
        }

        if (! $voucher) {
            return back()->with('error', sprintf('模板「%s」本期计算金额为 0，无需结转。', $template->name));
        }

        return back()->with('success', sprintf('模板「%s」已执行，凭证 %s。', $template->name, $voucher->voucher_no));
    }

    /** 一键执行本期所有适用模板 */
    public function runAll(Request $request)
    {
        $period = $this->period($request);
        if (! $period) {
            return back()->with('error', '请先选择会计期间。');
        }

        try {
            $result = $this->templates->runAll($period);
        } catch (\DomainException $e) {
            return back()->with('error', '批量执行失败：' . $e->getMessage());
        }

        if (! $result['vouchers']) {
            return back()->with('error', '本期没有需要执行的结转模板（已执行或金额为 0）。');
        }

        $nos = implode('、', array_map(fn ($v) => $v->voucher_no, $result['vouchers']));

        return back()->with('success', sprintf('已执行 %d 个模板（%s），跳过 %d 个。', count($result['vouchers']), $nos, $result['skipped']));
    }

    private function period(Request $request): ?GlPeriod
    {
        $code = $request->input('period');

        return $code
            ? GlPeriod::where('period_code', $code)->first()
            : GlPeriod::orderByDesc('period_code')->first();
    }

    /**
     * @param array<int, array<string, mixed>> $lines
     */
    private function syncLines(GlClosingTemplate $template, array $lines): void
    {
        $no = 1;
        foreach ($lines as $line) {
            GlClosingTemplateLine::create([
                'template_id' => $template->id,
                'line_no' => $no++,
                'debit_account' => $line['debit_account'],
                'credit_account' => $line['credit_account'],
                'basis' => $line['basis'],
                'source_account' => $line['source_account'] ?: null,
                'rate' => $line['rate'] ?? 0,
                'fixed_amount' => $line['fixed_amount'] ?? 0,
                'summary' => $line['summary'] ?? null,
            ]);
        }
    }
}