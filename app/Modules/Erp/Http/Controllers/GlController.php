<?php

declare(strict_types=1);

namespace App\Modules\Erp\Http\Controllers;

use App\Modules\Erp\Models\Finance\GlAccount;
use App\Modules\Erp\Models\Finance\GlPeriod;
use App\Modules\Erp\Models\Finance\GlVoucher;
use App\Modules\Erp\Models\Finance\GlVoucherLine;
use App\Modules\Erp\Services\GlClosingService;
use App\Modules\Erp\Services\GlClosingTemplateService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 总账（GL）：科目表、记账凭证、会计期间、三张报表。
 *
 * 参考目录 ruoyi-erp 的 fin/gl 有独立的总账模块；演示站此前只有应收应付/收付款，
 * 没有复式记账闭环。本控制器补上"科目 → 凭证 → 过账 → 试算平衡 / 资产负债表 / 利润表"。
 */
class GlController extends Controller
{
    public function __construct(
        protected GlClosingService $closing,
        protected GlClosingTemplateService $closingTemplates,
    ) {
    }

    /* ---------- 科目表 ---------- */

    public function accounts(Request $request)
    {
        $accounts = GlAccount::query()
            ->when($request->q, fn ($q, $kw) => $q->where('account_code', 'like', "%{$kw}%")
                ->orWhere('account_name', 'like', "%{$kw}%"))
            ->orderBy('account_code')
            ->get();

        $types = GlAccount::TYPES;

        return view('erp::finance.gl.accounts', compact('accounts', 'types'));
    }

    public function accountStore(Request $request)
    {
        $data = $request->validate([
            'account_code' => ['required', 'string', 'max:32', 'unique:gl_accounts,account_code'],
            'account_name' => ['required', 'string', 'max:100'],
            'account_type' => ['required', 'in:asset,liability,equity,income,expense'],
            'direction' => ['required', 'in:debit,credit'],
            'parent_code' => ['nullable', 'string', 'max:32'],
            'remark' => ['nullable', 'string', 'max:200'],
        ]);

        $parent = $data['parent_code'] ? GlAccount::where('account_code', $data['parent_code'])->first() : null;

        GlAccount::create([
            'account_code' => trim($data['account_code']),
            'account_name' => $data['account_name'],
            'account_type' => $data['account_type'],
            'direction' => $data['direction'],
            'parent_code' => $data['parent_code'] ?: null,
            'level' => $parent ? ((int) $parent->level + 1) : 1,
            'is_active' => true,
            'remark' => $data['remark'] ?? null,
        ]);

        return redirect()->route('erp.finance.gl.accounts')->with('success', '会计科目已创建。');
    }

    public function accountToggle(GlAccount $account)
    {
        $account->update(['is_active' => ! $account->is_active]);

        return back()->with('success', sprintf('科目 %s 已%s。', $account->account_code, $account->is_active ? '启用' : '停用'));
    }

    /* ---------- 会计期间 ---------- */

    public function periods()
    {
        $periods = GlPeriod::orderByDesc('period_code')->get();

        // 期间是否已完成期末结转（结转凭证按期间 ID 唯一）
        $closings = GlVoucher::where('source_type', GlClosingService::SOURCE)
            ->whereNotNull('source_id')
            ->get()->keyBy('source_id');

        return view('erp::finance.gl.periods', compact('periods', 'closings'));
    }

    public function periodStore(Request $request)
    {
        $data = $request->validate([
            'period_code' => ['required', 'regex:/^\d{4}-\d{2}$/', 'unique:gl_periods,period_code'],
        ]);

        $start = Carbon::createFromFormat('Y-m', $data['period_code'])->startOfMonth();

        GlPeriod::create([
            'period_code' => $data['period_code'],
            'start_date' => $start->toDateString(),
            'end_date' => $start->copy()->endOfMonth()->toDateString(),
            'status' => 'open',
        ]);

        return back()->with('success', '会计期间已创建：' . $data['period_code']);
    }

    public function periodClose(GlPeriod $period)
    {
        if ($period->isClosed()) {
            return back()->with('error', '该期间已结账，不能重复结账。');
        }

        // 未过账凭证必须先处理，否则结账后报表口径会漂移
        $drafts = GlVoucher::where('period_code', $period->period_code)->where('status', 'draft')->count();
        if ($drafts > 0) {
            return back()->with('error', "该期间还有 {$drafts} 张未过账凭证，请先过账再结账。");
        }

        // 月结标准动作：先跑结转模板（折旧/摊销/坏账等）→ 再把损益结转到本年利润 → 最后封账
        try {
            $templateResult = $this->closingTemplates->runAll($period);
            $closing = $this->closing->post($period);
        } catch (\DomainException $e) {
            return back()->with('error', '结账中止：' . $e->getMessage());
        }

        $period->update([
            'status' => 'closed',
            'closed_by' => auth()->id(),
            'closed_at' => now(),
        ]);

        $parts = [];
        if ($templateResult['vouchers']) {
            $parts[] = sprintf('执行结转模板 %d 个（%s）', count($templateResult['vouchers']), implode('、', array_map(fn ($v) => $v->voucher_no, $templateResult['vouchers'])));
        }
        $parts[] = $closing
            ? sprintf('损益结转凭证 %s', $closing->voucher_no)
            : '本期无损益发生额，未生成损益结转凭证';

        return back()->with('success', sprintf('期间 %s 已结账：%s。', $period->period_code, implode('，', $parts)));
    }

    /**
     * 只做期末结转（不结账）：便于先看结转凭证、再决定是否封账。
     */
    public function periodClosing(GlPeriod $period)
    {
        try {
            $voucher = $this->closing->post($period);
        } catch (\DomainException $e) {
            return back()->with('error', '期末结转失败：' . $e->getMessage());
        }

        if (! $voucher) {
            return back()->with('error', '本期没有损益发生额，无需结转。');
        }

        return back()->with('success', sprintf('期间 %s 已结转损益，凭证 %s。', $period->period_code, $voucher->voucher_no));
    }

    /**
     * 反结账：撤销结转凭证并重新开放期间（演示/纠错用，需 finance.gl.manage）。
     */
    public function periodReopen(GlPeriod $period)
    {
        if (! $period->isClosed()) {
            return back()->with('error', '该期间未结账，无需反结账。');
        }

        $this->closing->reopen($period);

        return back()->with('success', '期间 ' . $period->period_code . ' 已反结账（结转凭证已撤销）。');
    }

    /* ---------- 记账凭证 ---------- */

    public function vouchers(Request $request)
    {
        $vouchers = GlVoucher::query()
            ->when($request->period, fn ($q, $p) => $q->where('period_code', $p))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('voucher_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $periods = GlPeriod::orderByDesc('period_code')->get();

        return view('erp::finance.gl.vouchers', compact('vouchers', 'periods'));
    }

    public function voucherCreate()
    {
        $accounts = GlAccount::where('is_active', true)->orderBy('account_code')->get();
        $periods = GlPeriod::where('status', 'open')->orderByDesc('period_code')->get();

        return view('erp::finance.gl.voucher-create', compact('accounts', 'periods'));
    }

    public function voucherStore(Request $request)
    {
        $data = $request->validate([
            'period_code' => ['required', 'exists:gl_periods,period_code'],
            'voucher_date' => ['required', 'date'],
            'summary' => ['required', 'string', 'max:200'],
            'account_code' => ['required', 'array', 'min:2'],
            'account_code.*' => ['required', 'string', 'exists:gl_accounts,account_code'],
            'debit' => ['required', 'array', 'min:2'],
            'debit.*' => ['nullable', 'numeric', 'min:0'],
            'credit' => ['required', 'array', 'min:2'],
            'credit.*' => ['nullable', 'numeric', 'min:0'],
        ]);

        $period = GlPeriod::where('period_code', $data['period_code'])->first();
        if (! $period || $period->isClosed()) {
            return back()->withInput()->with('error', '该会计期间已结账或不存在，不能录入凭证。');
        }

        $lines = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;
        foreach ($data['account_code'] as $i => $code) {
            $debit = round((float) ($data['debit'][$i] ?? 0), 2);
            $credit = round((float) ($data['credit'][$i] ?? 0), 2);
            if ($debit <= 0 && $credit <= 0) {
                continue;
            }
            $account = GlAccount::where('account_code', $code)->first();
            $lines[] = [
                'line_no' => count($lines) + 1,
                'account_code' => $code,
                'account_name' => $account?->account_name,
                'debit' => $debit,
                'credit' => $credit,
            ];
            $totalDebit += $debit;
            $totalCredit += $credit;
        }

        if (count($lines) < 2) {
            return back()->withInput()->with('error', '凭证至少需要两条有金额的分录。');
        }
        if (abs($totalDebit - $totalCredit) >= 0.005) {
            return back()->withInput()->with('error', sprintf('借贷不平衡：借方 %.2f，贷方 %.2f。', $totalDebit, $totalCredit));
        }

        $voucher = DB::transaction(function () use ($data, $lines, $totalDebit, $totalCredit) {
            $seq = GlVoucher::where('period_code', $data['period_code'])->count() + 1;
            $no = 'PZ' . str_replace('-', '', $data['period_code']) . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);

            while (GlVoucher::where('voucher_no', $no)->exists()) {
                $seq++;
                $no = 'PZ' . str_replace('-', '', $data['period_code']) . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            }

            $voucher = GlVoucher::create([
                'voucher_no' => $no,
                'period_code' => $data['period_code'],
                'voucher_date' => $data['voucher_date'],
                'summary' => $data['summary'],
                'status' => 'draft',
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'created_by' => auth()->id(),
            ]);

            foreach ($lines as $line) {
                GlVoucherLine::create(array_merge($line, ['voucher_id' => $voucher->id]));
            }

            return $voucher;
        });

        return redirect()->route('erp.finance.gl.vouchers.show', $voucher)
            ->with('success', '凭证已保存（草稿）：' . $voucher->voucher_no);
    }

    public function voucherShow(GlVoucher $voucher)
    {
        $voucher->load('lines');

        return view('erp::finance.gl.voucher-show', compact('voucher'));
    }

    public function voucherPost(GlVoucher $voucher)
    {
        if ($voucher->status === 'posted') {
            return back()->with('error', '该凭证已过账。');
        }
        if (! $voucher->isBalanced()) {
            return back()->with('error', '借贷不平衡，不能过账。');
        }

        $period = GlPeriod::where('period_code', $voucher->period_code)->first();
        if (! $period || $period->isClosed()) {
            return back()->with('error', '所属会计期间已结账，不能过账。');
        }

        $voucher->update([
            'status' => 'posted',
            'posted_by' => auth()->id(),
            'posted_at' => now(),
        ]);

        return back()->with('success', '凭证已过账：' . $voucher->voucher_no);
    }

    /* ---------- 报表 ---------- */

    public function trialBalance(Request $request)
    {
        $periodCode = $request->period ?: GlPeriod::orderByDesc('period_code')->value('period_code');
        $period = $periodCode ? GlPeriod::where('period_code', $periodCode)->first() : null;

        $rows = [];
        $sumDebit = 0.0;
        $sumCredit = 0.0;
        $sumOpening = 0.0;

        if ($period) {
            $opening = $this->movementByAccount($period->start_date->toDateString(), null);
            $current = $this->movementByAccount($period->start_date->toDateString(), $period->end_date->toDateString());

            foreach (GlAccount::orderBy('account_code')->get() as $account) {
                $code = $account->account_code;
                $open = (float) ($opening[$code]['debit'] ?? 0) - (float) ($opening[$code]['credit'] ?? 0);
                $debit = (float) ($current[$code]['debit'] ?? 0);
                $credit = (float) ($current[$code]['credit'] ?? 0);
                $close = $open + $debit - $credit;

                if (abs($open) < 0.005 && abs($debit) < 0.005 && abs($credit) < 0.005) {
                    continue;
                }

                $rows[] = [
                    'account' => $account,
                    'opening' => round($open, 2),
                    'debit' => round($debit, 2),
                    'credit' => round($credit, 2),
                    'closing' => round($close, 2),
                ];
                $sumOpening += $open;
                $sumDebit += $debit;
                $sumCredit += $credit;
            }
        }

        $periods = GlPeriod::orderByDesc('period_code')->get();

        return view('erp::finance.gl.trial-balance', compact(
            'period', 'periods', 'rows', 'sumDebit', 'sumCredit', 'sumOpening'
        ));
    }

    public function balanceSheet(Request $request)
    {
        $periodCode = $request->period ?: GlPeriod::orderByDesc('period_code')->value('period_code');
        $period = $periodCode ? GlPeriod::where('period_code', $periodCode)->first() : null;

        $groups = ['asset' => [], 'liability' => [], 'equity' => []];
        $totals = ['asset' => 0.0, 'liability' => 0.0, 'equity' => 0.0];

        if ($period) {
            $opening = $this->movementByAccount($period->start_date->toDateString(), null);
            $current = $this->movementByAccount($period->start_date->toDateString(), $period->end_date->toDateString());

            foreach (GlAccount::whereIn('account_type', ['asset', 'liability', 'equity'])->orderBy('account_code')->get() as $account) {
                $code = $account->account_code;
                $open = (float) ($opening[$code]['debit'] ?? 0) - (float) ($opening[$code]['credit'] ?? 0);
                $debit = (float) ($current[$code]['debit'] ?? 0);
                $credit = (float) ($current[$code]['credit'] ?? 0);
                $balance = $open + $debit - $credit; // 借方为正

                // 负债/权益科目余额在贷方，展示为正数
                $amount = $account->account_type === 'asset' ? $balance : -$balance;
                if (abs($amount) < 0.005) {
                    continue;
                }

                $groups[$account->account_type][] = [
                    'account' => $account,
                    'code' => $account->account_code,
                    'name' => $account->account_name,
                    'amount' => round($amount, 2),
                ];
                $totals[$account->account_type] += $amount;
            }

            // 未结转损益：收入 - 成本费用 暂挂所有者权益（本年利润），
            // 否则当月利润未做结转凭证时资产 ≠ 负债 + 权益，报表会呈现假性不平。
            $incomeNet = 0.0;
            $expenseNet = 0.0;
            foreach (GlAccount::whereIn('account_type', ['income', 'expense'])->get() as $account) {
                $code = $account->account_code;
                $debit = (float) ($current[$code]['debit'] ?? 0);
                $credit = (float) ($current[$code]['credit'] ?? 0);
                if ($account->account_type === 'income') {
                    $incomeNet += $credit - $debit;
                } else {
                    $expenseNet += $debit - $credit;
                }
            }

            $profit = round($incomeNet - $expenseNet, 2);
            if (abs($profit) >= 0.005) {
                $groups['equity'][] = [
                    'account' => null,
                    'code' => '3103',
                    'name' => '本年利润（未结转）',
                    'amount' => $profit,
                ];
                $totals['equity'] += $profit;
            }
        }

        $periods = GlPeriod::orderByDesc('period_code')->get();

        return view('erp::finance.gl.balance-sheet', compact('period', 'periods', 'groups', 'totals'));
    }

    public function incomeStatement(Request $request)
    {
        $periodCode = $request->period ?: GlPeriod::orderByDesc('period_code')->value('period_code');
        $period = $periodCode ? GlPeriod::where('period_code', $periodCode)->first() : null;

        $income = [];
        $expense = [];
        $incomeTotal = 0.0;
        $expenseTotal = 0.0;

        if ($period) {
            // 利润表必须排除期末结转凭证，否则收入/费用被结转分录抵消，利润会显示为 0
            $current = $this->movementByAccount($period->start_date->toDateString(), $period->end_date->toDateString(), true);

            foreach (GlAccount::whereIn('account_type', ['income', 'expense'])->orderBy('account_code')->get() as $account) {
                $code = $account->account_code;
                $debit = (float) ($current[$code]['debit'] ?? 0);
                $credit = (float) ($current[$code]['credit'] ?? 0);

                if ($account->account_type === 'income') {
                    $amount = $credit - $debit;
                    if (abs($amount) < 0.005) {
                        continue;
                    }
                    $income[] = ['account' => $account, 'amount' => round($amount, 2)];
                    $incomeTotal += $amount;
                } else {
                    $amount = $debit - $credit;
                    if (abs($amount) < 0.005) {
                        continue;
                    }
                    $expense[] = ['account' => $account, 'amount' => round($amount, 2)];
                    $expenseTotal += $amount;
                }
            }
        }

        $periods = GlPeriod::orderByDesc('period_code')->get();
        $closing = $period ? $this->closing->existing($period) : null;

        return view('erp::finance.gl.income-statement', compact(
            'period', 'periods', 'income', 'expense', 'incomeTotal', 'expenseTotal', 'closing'
        ));
    }

    /**
     * 按科目汇总已过账凭证发生额。
     * $from 起（含），$to 止（含，null = 到 $from 之前）
     *
     * @return array<string, array{debit: float, credit: float}>
     */
    private function movementByAccount(string $from, ?string $to, bool $excludeClosing = false): array
    {
        $query = GlVoucherLine::query()
            ->join('gl_vouchers', 'gl_vouchers.id', '=', 'gl_voucher_lines.voucher_id')
            ->where('gl_vouchers.status', 'posted');

        if ($excludeClosing) {
            $query->where(fn ($q) => $q->whereNull('gl_vouchers.source_type')
                ->orWhere('gl_vouchers.source_type', '<>', GlClosingService::SOURCE));
        }

        // v2.1 起 gl_vouchers.voucher_date 为 datetime，字符串直接比 'YYYY-MM-DD' 会漏掉末日凭证，
        // 因此边界统一补全时间部分（SQLite / MySQL 行为一致）。
        if ($to === null) {
            $query->where('gl_vouchers.voucher_date', '<', $from . ' 00:00:00');
        } else {
            $query->whereBetween('gl_vouchers.voucher_date', [$from . ' 00:00:00', $to . ' 23:59:59']);
        }

        $rows = $query->selectRaw('gl_voucher_lines.account_code as code, SUM(gl_voucher_lines.debit) as debit, SUM(gl_voucher_lines.credit) as credit')
            ->groupBy('gl_voucher_lines.account_code')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[$row->code] = ['debit' => (float) $row->debit, 'credit' => (float) $row->credit];
        }

        return $result;
    }
}
