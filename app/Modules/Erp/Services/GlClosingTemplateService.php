<?php

declare(strict_types=1);

namespace App\Modules\Erp\Services;

use App\Modules\Erp\Models\Finance\GlAccount;
use App\Modules\Erp\Models\Finance\GlClosingTemplate;
use App\Modules\Erp\Models\Finance\GlClosingTemplateLine;
use App\Modules\Erp\Models\Finance\GlPeriod;
use App\Modules\Erp\Models\Finance\GlVoucher;
use App\Modules\Erp\Models\Finance\GlVoucherLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 期末结转模板执行器（月结的可配置部分）。
 *
 * 与 GlClosingService（损益 → 本年利润，固定口径）分工：
 *  - 本服务负责"折旧、摊销、坏账准备、附加税"这类需要按规则计算的结转；
 *  - 每个模板每月最多生成一张凭证（source_type=closing_template、source_id=模板ID、source_no=期间码），
 *    因此同一模板可跨月复用，同月重复执行幂等。
 */
class GlClosingTemplateService
{
    public const SOURCE = 'closing_template';

    public function __construct(protected GlPostingService $posting)
    {
    }

    public function existing(GlPeriod $period, GlClosingTemplate $template): ?GlVoucher
    {
        return GlVoucher::where('source_type', self::SOURCE)
            ->where('source_id', $template->id)
            ->where('source_no', $period->period_code)
            ->first();
    }

    /** 该期间需要执行的模板（启用 + 频率匹配） */
    public function applicable(GlPeriod $period): \Illuminate\Support\Collection
    {
        return GlClosingTemplate::with('lines')
            ->where('is_active', true)
            ->orderBy('code')
            ->get()
            ->filter(fn (GlClosingTemplate $t) => $t->appliesTo($period->period_code))
            ->values();
    }

    /**
     * 期间级预览：每个适用模板的计算结果、是否已执行。
     *
     * @return array<int, array{template: GlClosingTemplate, lines: array<int, array<string, mixed>>, total: float, voucher: ?GlVoucher, error: ?string}>
     */
    public function previewPeriod(GlPeriod $period): array
    {
        $rows = [];

        foreach ($this->applicable($period) as $template) {
            $error = null;
            $lines = [];

            try {
                $lines = $this->preview($period, $template);
            } catch (\DomainException $e) {
                $error = $e->getMessage();
            }

            $rows[] = [
                'template' => $template,
                'lines' => $lines,
                'total' => round(array_sum(array_column($lines, 'amount')), 2),
                'voucher' => $this->existing($period, $template),
                'error' => $error,
            ];
        }

        return $rows;
    }

    /**
     * 单模板计算：不写库。
     *
     * @return array<int, array{debit_account: string, debit_name: string, credit_account: string, credit_name: string, amount: float, summary: string, source: ?string}>
     *
     * @throws \DomainException 取数科目不存在 / 金额为 0
     */
    public function preview(GlPeriod $period, GlClosingTemplate $template): array
    {
        $lines = [];

        foreach ($template->lines as $line) {
            $amount = $this->amount($period, $line);
            if ($amount <= 0.004) {
                continue;
            }

            $debit = GlAccount::where('account_code', $line->debit_account)->first();
            $credit = GlAccount::where('account_code', $line->credit_account)->first();

            if (! $debit || ! $credit) {
                $missing = ! $debit ? $line->debit_account : $line->credit_account;
                throw new \DomainException(sprintf('模板「%s」引用了不存在的科目 %s', $template->name, $missing));
            }

            $lines[] = [
                'debit_account' => $debit->account_code,
                'debit_name' => $debit->account_name,
                'credit_account' => $credit->account_code,
                'credit_name' => $credit->account_name,
                'amount' => round($amount, 2),
                'summary' => $line->summary ?: $template->name,
                'source' => $line->basis === 'fixed' ? null : sprintf('%s %s × %s%%', $line->source_account, GlClosingTemplateLine::BASES[$line->basis] ?? $line->basis, rtrim(rtrim((string) $line->rate, '0'), '.')),
            ];
        }

        return $lines;
    }

    /**
     * 执行单个模板。金额为 0 时返回 null（不影响结账）。
     *
     * @throws \DomainException
     */
    public function run(GlPeriod $period, GlClosingTemplate $template): ?GlVoucher
    {
        if ($period->isClosed()) {
            throw new \DomainException('该期间已结账，不能执行结转模板。');
        }

        if ($voucher = $this->existing($period, $template)) {
            return $voucher;
        }

        $lines = $this->preview($period, $template);
        if (! $lines) {
            return null;
        }

        $total = round(array_sum(array_column($lines, 'amount')), 2);

        return DB::connection('erp')->transaction(function () use ($period, $template, $lines, $total) {
            $voucher = GlVoucher::create([
                'voucher_no' => $this->posting->nextVoucherNo($period->period_code),
                'period_code' => $period->period_code,
                'voucher_date' => $period->end_date?->toDateString() ?? now()->toDateString(),
                'summary' => sprintf('%s 期末结转：%s', $period->period_code, $template->name),
                'status' => 'posted',
                'source_type' => self::SOURCE,
                'source_id' => $template->id,
                'source_no' => $period->period_code,
                'total_debit' => $total,
                'total_credit' => $total,
                'created_by' => auth()->id(),
                'posted_by' => auth()->id(),
                'posted_at' => now(),
            ]);

            $no = 1;
            foreach ($lines as $line) {
                GlVoucherLine::create([
                    'voucher_id' => $voucher->id,
                    'line_no' => $no++,
                    'account_code' => $line['debit_account'],
                    'account_name' => $line['debit_name'],
                    'summary' => $line['summary'],
                    'debit' => $line['amount'],
                    'credit' => 0,
                ]);

                GlVoucherLine::create([
                    'voucher_id' => $voucher->id,
                    'line_no' => $no++,
                    'account_code' => $line['credit_account'],
                    'account_name' => $line['credit_name'],
                    'summary' => $line['summary'],
                    'debit' => 0,
                    'credit' => $line['amount'],
                ]);
            }

            Log::info('期末结转模板已执行', [
                'period' => $period->period_code,
                'template' => $template->code,
                'voucher_no' => $voucher->voucher_no,
                'amount' => $total,
            ]);

            return $voucher;
        });
    }

    /**
     * 批量执行该期间所有适用模板。
     *
     * @return array{vouchers: array<int, GlVoucher>, skipped: int}
     */
    public function runAll(GlPeriod $period): array
    {
        $vouchers = [];
        $skipped = 0;

        foreach ($this->applicable($period) as $template) {
            if ($this->existing($period, $template)) {
                $skipped++;

                continue;
            }

            $voucher = $this->run($period, $template);
            if ($voucher) {
                $vouchers[] = $voucher;
            } else {
                $skipped++;
            }
        }

        return ['vouchers' => $vouchers, 'skipped' => $skipped];
    }

    /**
     * 模板行金额。
     *
     * @throws \DomainException 取数科目不存在
     */
    private function amount(GlPeriod $period, GlClosingTemplateLine $line): float
    {
        return match ($line->basis) {
            'fixed' => (float) $line->fixed_amount,
            'balance_rate' => round($this->sourceBalance($period, $line->source_account) * ((float) $line->rate / 100), 2),
            'period_rate' => round($this->sourcePeriodAmount($period, $line->source_account) * ((float) $line->rate / 100), 2),
            default => throw new \DomainException('未知的取数方式：' . $line->basis),
        };
    }

    /** 来源科目截至期间末的余额（按科目余额方向取正数） */
    private function sourceBalance(GlPeriod $period, ?string $code): float
    {
        $account = $this->requireAccount($code);

        $row = GlVoucherLine::query()
            ->join('gl_vouchers', 'gl_vouchers.id', '=', 'gl_voucher_lines.voucher_id')
            ->where('gl_vouchers.status', 'posted')
            ->where('gl_vouchers.voucher_date', '<=', $period->end_date->toDateString() . ' 23:59:59')
            ->where('gl_voucher_lines.account_code', $account->account_code)
            ->selectRaw('COALESCE(SUM(gl_voucher_lines.debit),0) as d, COALESCE(SUM(gl_voucher_lines.credit),0) as c')
            ->first();

        $debit = (float) ($row->d ?? 0);
        $credit = (float) ($row->c ?? 0);

        return $account->direction === 'credit' ? $credit - $debit : $debit - $credit;
    }

    /** 来源科目本期净发生额（绝对值） */
    private function sourcePeriodAmount(GlPeriod $period, ?string $code): float
    {
        $account = $this->requireAccount($code);

        $row = GlVoucherLine::query()
            ->join('gl_vouchers', 'gl_vouchers.id', '=', 'gl_voucher_lines.voucher_id')
            ->where('gl_vouchers.status', 'posted')
            ->where('gl_vouchers.period_code', $period->period_code)
            ->where('gl_voucher_lines.account_code', $account->account_code)
            ->selectRaw('COALESCE(SUM(gl_voucher_lines.debit),0) as d, COALESCE(SUM(gl_voucher_lines.credit),0) as c')
            ->first();

        return abs((float) ($row->d ?? 0) - (float) ($row->c ?? 0));
    }

    private function requireAccount(?string $code): GlAccount
    {
        $account = $code ? GlAccount::where('account_code', $code)->first() : null;

        if (! $account) {
            throw new \DomainException('取数科目不存在：' . ($code ?: '未填写'));
        }

        return $account;
    }
}