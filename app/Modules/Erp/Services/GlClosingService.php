<?php

declare(strict_types=1);

namespace App\Modules\Erp\Services;

use App\Modules\Erp\Models\Finance\GlAccount;
use App\Modules\Erp\Models\Finance\GlPeriod;
use App\Modules\Erp\Models\Finance\GlVoucher;
use App\Modules\Erp\Models\Finance\GlVoucherLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 期末结转（月结）：把本期损益类科目余额结转到「本年利润」。
 *
 * 分录（按本期已过账凭证的净发生额）：
 *   借 各收入科目   = 该科目贷方净额
 *   贷 本年利润 3103 = 收入合计 - 费用合计（净亏损则改为借方）
 *   借 本年利润 3103 = 费用合计（仅在净亏损时与上一行合并为一行借方）
 *   贷 各成本费用科目 = 该科目借方净额
 *
 * 两个要点：
 *  1) 结转凭证 source_type='period_close'、source_id=期间 ID —— 同一期间只结转一次（幂等）；
 *  2) 利润表取数时必须排除结转凭证，否则收入/费用被自己抵消，报表会显示 0 利润。
 */
class GlClosingService
{
    public const SOURCE = 'period_close';

    public const ACC_PROFIT = '3103';

    public function __construct(protected GlPostingService $posting)
    {
    }

    public function existing(GlPeriod $period): ?GlVoucher
    {
        return GlVoucher::where('source_type', self::SOURCE)->where('source_id', $period->id)->first();
    }

    /**
     * 结转预览：不写库，供页面展示"本期将结转多少"。
     *
     * @return array{income: array<int, array{account: GlAccount, amount: float}>, expense: array<int, array{account: GlAccount, amount: float}>, income_total: float, expense_total: float, profit: float}
     */
    public function preview(GlPeriod $period): array
    {
        $movements = $this->movements($period);
        $income = [];
        $expense = [];
        $incomeTotal = 0.0;
        $expenseTotal = 0.0;

        foreach (GlAccount::whereIn('account_type', ['income', 'expense'])->orderBy('account_code')->get() as $account) {
            $m = $movements[$account->account_code] ?? ['debit' => 0.0, 'credit' => 0.0];

            if ($account->account_type === 'income') {
                $amount = round($m['credit'] - $m['debit'], 2);
                if (abs($amount) < 0.005) {
                    continue;
                }
                $income[] = ['account' => $account, 'amount' => $amount];
                $incomeTotal += $amount;
            } else {
                $amount = round($m['debit'] - $m['credit'], 2);
                if (abs($amount) < 0.005) {
                    continue;
                }
                $expense[] = ['account' => $account, 'amount' => $amount];
                $expenseTotal += $amount;
            }
        }

        return [
            'income' => $income,
            'expense' => $expense,
            'income_total' => round($incomeTotal, 2),
            'expense_total' => round($expenseTotal, 2),
            'profit' => round($incomeTotal - $expenseTotal, 2),
        ];
    }

    /**
     * 生成并过账结转凭证。本期没有损益发生额时返回 null（无可结转）。
     *
     * @throws \DomainException 期间已结账 / 仍有未过账凭证 / 缺本年利润科目
     */
    public function post(GlPeriod $period): ?GlVoucher
    {
        if ($voucher = $this->existing($period)) {
            return $voucher;
        }
        if ($period->isClosed()) {
            throw new \DomainException('该期间已结账，不能重复结转。');
        }

        $drafts = GlVoucher::where('period_code', $period->period_code)->where('status', 'draft')->count();
        if ($drafts > 0) {
            throw new \DomainException("该期间还有 {$drafts} 张未过账凭证，请先过账再结转。");
        }

        $preview = $this->preview($period);
        if (! $preview['income'] && ! $preview['expense']) {
            return null;
        }

        $profitAccount = GlAccount::where('account_code', self::ACC_PROFIT)->first();
        if (! $profitAccount) {
            throw new \DomainException('缺少会计科目 ' . self::ACC_PROFIT . ' 本年利润，请先到「会计科目」维护。');
        }

        $lines = [];
        foreach ($preview['income'] as $row) {
            $lines[] = [$row['account']->account_code, $row['account']->account_name, $row['amount'], 0.0, '结转收入：' . $row['account']->account_name];
        }

        $net = $preview['profit'];
        if (abs($net) >= 0.005) {
            $lines[] = $net > 0
                ? [self::ACC_PROFIT, $profitAccount->account_name, 0.0, $net, '本期净利润转入']
                : [self::ACC_PROFIT, $profitAccount->account_name, -$net, 0.0, '本期净亏损转入'];
        }

        foreach ($preview['expense'] as $row) {
            $lines[] = [$row['account']->account_code, $row['account']->account_name, 0.0, $row['amount'], '结转成本费用：' . $row['account']->account_name];
        }

        $totalDebit = round(array_sum(array_column($lines, 2)), 2);
        $totalCredit = round(array_sum(array_column($lines, 3)), 2);
        if (abs($totalDebit - $totalCredit) >= 0.005) {
            throw new \DomainException(sprintf('结转凭证借贷不平（借 %.2f / 贷 %.2f），请检查本期凭证。', $totalDebit, $totalCredit));
        }

        return DB::connection('erp')->transaction(function () use ($period, $lines, $totalDebit, $totalCredit) {
            $voucher = GlVoucher::create([
                'voucher_no' => $this->posting->nextVoucherNo($period->period_code),
                'period_code' => $period->period_code,
                'voucher_date' => $period->end_date?->toDateString() ?? now()->toDateString(),
                'summary' => $period->period_code . ' 期末结转损益',
                'status' => 'posted',
                'source_type' => self::SOURCE,
                'source_id' => $period->id,
                'source_no' => $period->period_code,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'created_by' => auth()->id(),
                'posted_by' => auth()->id(),
                'posted_at' => now(),
            ]);

            foreach ($lines as $i => [$code, $name, $debit, $credit, $remark]) {
                GlVoucherLine::create([
                    'voucher_id' => $voucher->id,
                    'line_no' => $i + 1,
                    'account_code' => $code,
                    'account_name' => $name,
                    'summary' => $remark,
                    'debit' => $debit,
                    'credit' => $credit,
                ]);
            }

            Log::info('期末结转完成', [
                'period' => $period->period_code,
                'voucher_no' => $voucher->voucher_no,
                'profit' => $totalCredit - $totalDebit,
            ]);

            return $voucher;
        });
    }

    /**
     * 反结账：删掉该期间的结转凭证，并把期间置回开放。
     */
    public function reopen(GlPeriod $period): void
    {
        DB::connection('erp')->transaction(function () use ($period) {
            $vouchers = GlVoucher::where('source_type', self::SOURCE)->where('source_id', $period->id)->get();
            foreach ($vouchers as $voucher) {
                GlVoucherLine::where('voucher_id', $voucher->id)->delete();
                $voucher->delete();
            }

            $period->update(['status' => 'open', 'closed_by' => null, 'closed_at' => null]);
        });

        Log::info('反结账完成', ['period' => $period->period_code, 'user_id' => auth()->id()]);
    }

    /**
     * 本期已过账、且非结转凭证的分科目发生额。
     *
     * @return array<string, array{debit: float, credit: float}>
     */
    private function movements(GlPeriod $period): array
    {
        $rows = GlVoucherLine::query()
            ->join('gl_vouchers', 'gl_vouchers.id', '=', 'gl_voucher_lines.voucher_id')
            ->where('gl_vouchers.status', 'posted')
            ->where('gl_vouchers.period_code', $period->period_code)
            ->where(fn ($q) => $q->whereNull('gl_vouchers.source_type')->orWhere('gl_vouchers.source_type', '<>', self::SOURCE))
            ->selectRaw('gl_voucher_lines.account_code as code, SUM(gl_voucher_lines.debit) as debit, SUM(gl_voucher_lines.credit) as credit')
            ->groupBy('gl_voucher_lines.account_code')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[$row->code] = ['debit' => (float) $row->debit, 'credit' => (float) $row->credit];
        }

        return $result;
    }
}