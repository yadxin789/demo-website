<?php

declare(strict_types=1);

namespace App\Modules\Erp\Services;

use App\Modules\Erp\Models\Finance\GlAccount;
use App\Modules\Erp\Models\Finance\GlPeriod;
use App\Modules\Erp\Models\Finance\GlVoucher;
use App\Modules\Erp\Models\Finance\GlVoucherLine;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 年度结转（年结）。
 *
 * 年结 = 12 月结账之后的三件事：
 *  1) 把「3103 本年利润」余额转入「3104 未分配利润」（利润在贷方，亏损在借方）；
 *  2) 生成次年 1—12 月会计期间，保证下一年能继续记账；
 *  3) 以年结凭证（source_type=year_close、source_no=年度）标记该年度已年结，幂等可查。
 *
 * 年结凭证的 period_code 记为 12 月，source_id 用 12 月期间 ID —— 这样"哪一年结的、结在哪个月"
 * 两个维度都能直接查出来；之所以允许在已结账期间写这张凭证，是因为它属于年度动作而非月度业务。
 */
class GlYearEndService
{
    public const SOURCE = 'year_close';

    public const ACC_PROFIT = '3103';

    public const ACC_RETAINED = '3104';

    public function __construct(protected GlPostingService $posting)
    {
    }

    public function existing(int $year): ?GlVoucher
    {
        return GlVoucher::where('source_type', self::SOURCE)->where('source_no', (string) $year)->first();
    }

    public function decemberPeriod(int $year): ?GlPeriod
    {
        return GlPeriod::where('period_code', $year . '-12')->first();
    }

    /**
     * 年结预览。
     *
     * @return array{year: int, december: ?GlPeriod, december_closed: bool, profit: float, retained: float, voucher: ?GlVoucher, next_year_periods: int, can_close: bool, reason: ?string}
     */
    public function preview(int $year): array
    {
        $december = $this->decemberPeriod($year);
        $voucher = $this->existing($year);
        $profit = $december ? $this->profitBalance($december) : 0.0;
        $retained = $december ? $this->accountBalance(self::ACC_RETAINED, $december) : 0.0;

        $reason = null;
        if (! $december) {
            $reason = $year . ' 年度没有 12 月会计期间，请先在「会计期间」创建。';
        } elseif (! $december->isClosed()) {
            $reason = $year . ' 年 12 月尚未结账，请先完成 12 月结账（结账会自动结转损益）。';
        } elseif (! GlAccount::where('account_code', self::ACC_RETAINED)->exists()) {
            $reason = '缺少会计科目 3104 未分配利润，请先到「会计科目」维护。';
        }

        return [
            'year' => $year,
            'december' => $december,
            'december_closed' => (bool) $december?->isClosed(),
            'profit' => $profit,
            'retained' => $retained,
            'voucher' => $voucher,
            'next_year_periods' => GlPeriod::where('period_code', 'like', ($year + 1) . '-%')->count(),
            'can_close' => $voucher !== null || $reason === null,
            'reason' => $voucher ? null : $reason,
        ];
    }

    /**
     * 执行年结：3103 → 3104 + 生成次年期间。
     *
     * @throws \DomainException 12 月未结账 / 缺科目
     */
    public function close(int $year): ?GlVoucher
    {
        if ($voucher = $this->existing($year)) {
            $this->ensureNextYearPeriods($year);

            return $voucher;
        }

        $december = $this->decemberPeriod($year);
        if (! $december) {
            throw new \DomainException($year . ' 年度缺少 12 月会计期间，请先创建。');
        }
        if (! $december->isClosed()) {
            throw new \DomainException($year . ' 年 12 月尚未结账，请先到「会计期间」完成 12 月结账。');
        }

        $retainedAccount = GlAccount::where('account_code', self::ACC_RETAINED)->first();
        if (! $retainedAccount) {
            throw new \DomainException('缺少会计科目 3104 未分配利润，请先到「会计科目」维护。');
        }

        $profit = round($this->profitBalance($december), 2);
        $voucher = null;

        if (abs($profit) >= 0.005) {
            $profitAccount = GlAccount::where('account_code', self::ACC_PROFIT)->first()
                ?? throw new \DomainException('缺少会计科目 3103 本年利润。');

            $voucher = DB::connection('erp')->transaction(function () use ($year, $december, $profit, $profitAccount, $retainedAccount) {
                $amount = abs($profit);

                $voucher = GlVoucher::create([
                    'voucher_no' => $this->posting->nextVoucherNo($december->period_code),
                    'period_code' => $december->period_code,
                    'voucher_date' => $december->end_date?->toDateString() ?? ($year . '-12-31'),
                    'summary' => $year . ' 年度结转：本年利润转入未分配利润',
                    'status' => 'posted',
                    'source_type' => self::SOURCE,
                    'source_id' => $december->id,
                    'source_no' => (string) $year,
                    'total_debit' => $amount,
                    'total_credit' => $amount,
                    'created_by' => auth()->id(),
                    'posted_by' => auth()->id(),
                    'posted_at' => now(),
                ]);

                // 盈利：借 3103 / 贷 3104；亏损：借 3104 / 贷 3103
                $debit = $profit > 0 ? $profitAccount : $retainedAccount;
                $credit = $profit > 0 ? $retainedAccount : $profitAccount;

                foreach ([[$debit, 'debit'], [$credit, 'credit']] as $i => [$account, $side]) {
                    GlVoucherLine::create([
                        'voucher_id' => $voucher->id,
                        'line_no' => $i + 1,
                        'account_code' => $account->account_code,
                        'account_name' => $account->account_name,
                        'summary' => $year . ' 年度结转',
                        'debit' => $side === 'debit' ? $amount : 0,
                        'credit' => $side === 'credit' ? $amount : 0,
                    ]);
                }

                return $voucher;
            });

            Log::info('年度结转完成', ['year' => $year, 'voucher_no' => $voucher->voucher_no, 'profit' => $profit]);
        }

        $this->ensureNextYearPeriods($year);

        return $voucher;
    }

    /**
     * 反年结：删除年结凭证；次年期间若尚未使用则一并删除，否则保留并返回提示。
     *
     * @return array{voucher_deleted: bool, periods_deleted: int, periods_kept: int}
     */
    public function reopen(int $year): array
    {
        $deleted = false;

        DB::connection('erp')->transaction(function () use ($year, &$deleted) {
            foreach (GlVoucher::where('source_type', self::SOURCE)->where('source_no', (string) $year)->get() as $voucher) {
                GlVoucherLine::where('voucher_id', $voucher->id)->delete();
                $voucher->delete();
                $deleted = true;
            }
        });

        $periodsDeleted = 0;
        $periodsKept = 0;

        foreach (GlPeriod::where('period_code', 'like', ($year + 1) . '-%')->orderBy('period_code')->get() as $period) {
            $hasVoucher = GlVoucher::where('period_code', $period->period_code)->exists();

            if ($hasVoucher) {
                $periodsKept++;

                continue;
            }

            $period->delete();
            $periodsDeleted++;
        }

        Log::info('反年结完成', [
            'year' => $year,
            'voucher_deleted' => $deleted,
            'periods_deleted' => $periodsDeleted,
            'periods_kept' => $periodsKept,
            'user_id' => auth()->id(),
        ]);

        return ['voucher_deleted' => $deleted, 'periods_deleted' => $periodsDeleted, 'periods_kept' => $periodsKept];
    }

    /** 某年度已年结的年份列表（供页面展示） */
    public function closedYears(): array
    {
        return GlVoucher::where('source_type', self::SOURCE)
            ->pluck('source_no')->map(fn ($v) => (int) $v)->unique()->sort()->values()->all();
    }

    /**
     * 生成次年 1—12 月期间（已存在则跳过）。
     *
     * @return array{created: int, skipped: int}
     */
    public function ensureNextYearPeriods(int $year): array
    {
        $created = 0;
        $skipped = 0;

        for ($month = 1; $month <= 12; $month++) {
            $code = sprintf('%d-%02d', $year + 1, $month);
            $start = Carbon::create($year + 1, $month, 1);

            $period = GlPeriod::firstOrCreate(
                ['period_code' => $code],
                [
                    'start_date' => $start->toDateString(),
                    'end_date' => $start->copy()->endOfMonth()->toDateString(),
                    'status' => 'open',
                ]
            );

            $period->wasRecentlyCreated ? $created++ : $skipped++;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /** 3103 截止 12 月末的余额（贷记为正） */
    private function profitBalance(GlPeriod $december): float
    {
        return -$this->accountBalance(self::ACC_PROFIT, $december);
    }

    /** 科目截至期间末余额（借方为正） */
    private function accountBalance(string $code, GlPeriod $period): float
    {
        $row = GlVoucherLine::query()
            ->join('gl_vouchers', 'gl_vouchers.id', '=', 'gl_voucher_lines.voucher_id')
            ->where('gl_vouchers.status', 'posted')
            ->where('gl_vouchers.voucher_date', '<=', $period->end_date->toDateString() . ' 23:59:59')
            ->where('gl_voucher_lines.account_code', $code)
            ->selectRaw('COALESCE(SUM(gl_voucher_lines.debit),0) as d, COALESCE(SUM(gl_voucher_lines.credit),0) as c')
            ->first();

        return round((float) ($row->d ?? 0) - (float) ($row->c ?? 0), 2);
    }
}