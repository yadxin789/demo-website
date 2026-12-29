<?php

declare(strict_types=1);

namespace App\Modules\Erp\Services;

use App\Modules\Erp\Models\Finance\CustomerInvoice;
use App\Modules\Erp\Models\Finance\GlAccount;
use App\Modules\Erp\Models\Finance\GlPeriod;
use App\Modules\Erp\Models\Finance\GlVoucher;
use App\Modules\Erp\Models\Finance\GlVoucherLine;
use App\Modules\Erp\Models\Finance\Payment;
use App\Modules\Erp\Models\Finance\SupplierBill;
use App\Modules\Erp\Models\Purchasing\GoodsReceipt;
use App\Modules\Erp\Models\Sales\Shipment;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 业务单据 → 总账自动记账（财务闭环核心）。
 *
 * 五类单据的记账口径（单币种，本位币 CNY）：
 *  客户发票  customer_invoice  借 应收账款(1122)=价+税   贷 主营业务收入(4001)=价  贷 应交税费(2221)=税
 *  供应商账单 supplier_bill     借 原材料(1403)=账单金额  贷 应付账款(2202)=账单金额
 *  收付款    payment           收款 借 银行存款(1002) 贷 应收账款(1122)；付款 借 应付账款(2202) 贷 银行存款(1002)
 *  采购入库  goods_receipt      借 原材料(1403)=Σ(合格数量×采购单价)  贷 应付账款(2202)=同额（暂估入库）
 *  销售出库  shipment           借 主营业务成本(5001)=Σ结转成本       贷 库存商品(1405)=同额
 *
 * 三条硬约束：
 *  1) 幂等：gl_vouchers(source_type, source_id) 唯一，同一单据只生成一张凭证；
 *  2) 借贷必须平衡，不平直接拒绝写库；
 *  3) 只往"开放期间"记账：单据月份已结账/未建期间时，落到最新开放期间，并在摘要里标注原始单据日期。
 */
class GlPostingService
{
    public const TYPE_CUSTOMER_INVOICE = 'customer_invoice';
    public const TYPE_SUPPLIER_BILL = 'supplier_bill';
    public const TYPE_PAYMENT = 'payment';
    public const TYPE_GOODS_RECEIPT = 'goods_receipt';
    public const TYPE_SHIPMENT = 'shipment';

    public const TYPES = [
        self::TYPE_CUSTOMER_INVOICE => '客户发票',
        self::TYPE_SUPPLIER_BILL => '供应商账单',
        self::TYPE_PAYMENT => '收付款',
        self::TYPE_GOODS_RECEIPT => '采购入库',
        self::TYPE_SHIPMENT => '销售出库',
        'period_close' => '期末结转',
        'closing_template' => '结转模板',
        'year_close' => '年度结转',
    ];

    /**
     * 可记账的单据状态（两套词表并存：业务动作写入的英文枚举 / 演示数据沿用的简化状态）。
     * 审批中(pending_approval)、待执行(pending/approved)、检验中(inspecting)、在途(in_transit) 一律不记账。
     */
    public const POSTABLE = [
        self::TYPE_CUSTOMER_INVOICE => ['unpaid', 'open', 'partial', 'paid'],
        self::TYPE_SUPPLIER_BILL => ['unpaid', 'open', 'partial', 'paid'],
        self::TYPE_PAYMENT => ['executed', 'paid'],
        self::TYPE_GOODS_RECEIPT => ['qc_passed', 'completed', 'closed'],
        self::TYPE_SHIPMENT => ['shipped', 'delivered'],
    ];

    /** 科目编码 → 记账角色（科目不存在时报错而不是写脏账） */
    public const ACC_BANK = '1002';
    public const ACC_AR = '1122';
    public const ACC_MATERIAL = '1403';
    public const ACC_FINISHED = '1405';
    public const ACC_TAX = '2221';
    public const ACC_AP = '2202';
    public const ACC_REVENUE = '4001';
    public const ACC_COGS = '5001';

    /** @var array<string, GlAccount> */
    private array $accountCache = [];

    /* ================= 对外入口 ================= */

    public function existing(string $type, int $id): ?GlVoucher
    {
        return GlVoucher::where('source_type', $type)->where('source_id', $id)->first();
    }

    public function isPosted(string $type, int $id): bool
    {
        return $this->existing($type, $id) !== null;
    }

    /**
     * 生成并直接过账一张凭证。已生成过则返回原凭证（幂等）。
     *
     * @throws \DomainException 单据不可记账 / 缺科目 / 金额为 0 / 没有开放期间
     */
    public function post(string $type, int $id): GlVoucher
    {
        if ($voucher = $this->existing($type, $id)) {
            return $voucher;
        }

        $document = $this->loadDocument($type, $id);
        $this->guardDocument($type, $document);

        $built = $this->build($type, $document);
        $lines = $built['lines'];

        $totalDebit = round(array_sum(array_column($lines, 'debit')), 2);
        $totalCredit = round(array_sum(array_column($lines, 'credit')), 2);

        if ($totalDebit <= 0) {
            throw new \DomainException(sprintf('%s %s 的记账金额为 0，不生成凭证。', self::TYPES[$type] ?? $type, $built['doc_no']));
        }
        if (abs($totalDebit - $totalCredit) >= 0.005) {
            throw new \DomainException(sprintf('借贷不平（借 %.2f / 贷 %.2f），拒绝生成凭证。', $totalDebit, $totalCredit));
        }

        $period = $this->resolvePeriod($built['date']);
        $summary = $built['summary'];
        if ($period->period_code !== substr($built['date'], 0, 7)) {
            $summary .= sprintf('（原始单据日期 %s，记账期间 %s）', $built['date'], $period->period_code);
        }

        // 凭证日期必须落在记账期间内：三张报表都按 voucher_date 区间取数，
        // 若沿用已结账月份的单据日期，这笔业务会永远挂在"期初"而不进本期损益，导致资产负债表假性不平。
        $voucherDate = $this->clampToPeriod($built['date'], $period);

        return DB::connection('erp')->transaction(function () use ($type, $document, $built, $lines, $period, $summary, $voucherDate, $totalDebit, $totalCredit) {
            $voucher = GlVoucher::create([
                'voucher_no' => $this->nextVoucherNo($period->period_code),
                'period_code' => $period->period_code,
                'voucher_date' => $voucherDate,
                'summary' => mb_substr($summary, 0, 200),
                'status' => 'posted',
                'source_type' => $type,
                'source_id' => (int) $document->getKey(),
                'source_no' => $built['doc_no'],
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'created_by' => auth()->id(),
                'posted_by' => auth()->id(),
                'posted_at' => now(),
            ]);

            foreach ($lines as $i => $line) {
                GlVoucherLine::create([
                    'voucher_id' => $voucher->id,
                    'line_no' => $i + 1,
                    'account_code' => $line['code'],
                    'account_name' => $this->accountName($line['code']),
                    'summary' => $line['summary'] ?? null,
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                ]);
            }

            Log::info('业务单据已生成总账凭证', [
                'source_type' => $type,
                'source_id' => $document->getKey(),
                'voucher_no' => $voucher->voucher_no,
                'amount' => $totalDebit,
            ]);

            return $voucher;
        });
    }

    /**
     * 业务动作后调用：失败只记日志，不影响业务单据本身（可到"业务凭证中心"补生成）。
     */
    public function tryPost(string $type, int $id): ?GlVoucher
    {
        try {
            return $this->post($type, $id);
        } catch (\Throwable $e) {
            Log::warning('业务单据自动记账失败', [
                'source_type' => $type,
                'source_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * 某类单据"是否可记账/为何不能记账"——供凭证中心展示原因。
     */
    public function blockedReason(string $type, Model $document): ?string
    {
        try {
            $this->guardDocument($type, $document);
            $built = $this->build($type, $document);

            return array_sum(array_column($built['lines'], 'debit')) <= 0 ? '记账金额为 0' : null;
        } catch (\Throwable $e) {
            return $e->getMessage();
        }
    }

    /* ================= 单据装载与状态闸门 ================= */

    private function loadDocument(string $type, int $id): Model
    {
        $model = match ($type) {
            self::TYPE_CUSTOMER_INVOICE => CustomerInvoice::withoutGlobalScopes(),
            self::TYPE_SUPPLIER_BILL => SupplierBill::withoutGlobalScopes(),
            self::TYPE_PAYMENT => Payment::query(),
            self::TYPE_GOODS_RECEIPT => GoodsReceipt::withoutGlobalScopes()->with('lines'),
            self::TYPE_SHIPMENT => Shipment::query()->with('lines'),
            default => throw new \DomainException('未知的业务单据类型：' . $type),
        };

        $document = $model->find($id);
        if (! $document) {
            throw new \DomainException(sprintf('%s #%d 不存在', self::TYPES[$type] ?? $type, $id));
        }

        return $document;
    }

    private function guardDocument(string $type, Model $document): void
    {
        $status = (string) ($document->status ?? '');
        $allowed = self::POSTABLE[$type] ?? [];

        if (! in_array($status, $allowed, true)) {
            throw new \DomainException(sprintf('单据状态 %s 不可记账', $status ?: '空'));
        }
    }

    /* ================= 各单据的记账凭证明细 ================= */

    /**
     * @return array{date:string, doc_no:string, summary:string, lines:array<int, array{code:string,debit:float,credit:float,summary?:string}>}
     */
    private function build(string $type, Model $document): array
    {
        return match ($type) {
            self::TYPE_CUSTOMER_INVOICE => $this->buildCustomerInvoice($document),
            self::TYPE_SUPPLIER_BILL => $this->buildSupplierBill($document),
            self::TYPE_PAYMENT => $this->buildPayment($document),
            self::TYPE_GOODS_RECEIPT => $this->buildGoodsReceipt($document),
            self::TYPE_SHIPMENT => $this->buildShipment($document),
            default => throw new \DomainException('未知的业务单据类型：' . $type),
        };
    }

    private function buildCustomerInvoice(CustomerInvoice $invoice): array
    {
        $amount = round((float) $invoice->amount, 2);
        $tax = round((float) $invoice->tax_amount, 2);
        $total = round($amount + $tax, 2);

        $lines = [$this->line(self::ACC_AR, $total, 0, '应收 ' . $invoice->invoice_no)];
        $lines[] = $this->line(self::ACC_REVENUE, 0, $amount, '销售收入');
        if ($tax > 0) {
            $lines[] = $this->line(self::ACC_TAX, 0, $tax, '销项税额');
        }

        return [
            'date' => $invoice->invoice_date?->toDateString() ?? now()->toDateString(),
            'doc_no' => $invoice->invoice_no,
            'summary' => sprintf('销售发票 %s 确认收入', $invoice->invoice_no),
            'lines' => $lines,
        ];
    }

    private function buildSupplierBill(SupplierBill $bill): array
    {
        $amount = round((float) $bill->amount, 2);

        return [
            'date' => $bill->bill_date?->toDateString() ?? now()->toDateString(),
            'doc_no' => $bill->bill_no,
            'summary' => sprintf('供应商账单 %s 确认应付', $bill->bill_no),
            'lines' => [
                $this->line(self::ACC_MATERIAL, $amount, 0, '采购入库/费用'),
                $this->line(self::ACC_AP, 0, $amount, '应付 ' . $bill->bill_no),
            ],
        ];
    }

    private function buildPayment(Payment $payment): array
    {
        $amount = round((float) $payment->amount, 2);
        $isIn = $payment->direction === 'in';

        return [
            'date' => $payment->paid_at?->toDateString() ?? now()->toDateString(),
            'doc_no' => $payment->payment_no,
            'summary' => sprintf('%s %s', $isIn ? '收款' : '付款', $payment->payment_no),
            'lines' => $isIn
                ? [
                    $this->line(self::ACC_BANK, $amount, 0, '银行收款'),
                    $this->line(self::ACC_AR, 0, $amount, '冲减应收'),
                ]
                : [
                    $this->line(self::ACC_AP, $amount, 0, '冲减应付'),
                    $this->line(self::ACC_BANK, 0, $amount, '银行付款'),
                ],
        ];
    }

    private function buildGoodsReceipt(GoodsReceipt $receipt): array
    {
        $receipt->loadMissing('lines');
        $amount = 0.0;

        // 暂估入库金额 = Σ 实收数量 × 采购订单单价（无订单价时用物料成本价兜底）
        $poPrices = [];
        if ($receipt->po_id) {
            $poLines = DB::connection('erp')->table('purchase_order_lines')
                ->where('purchase_order_id', $receipt->po_id)
                ->get(['material_id', 'unit_price']);
            foreach ($poLines as $row) {
                $poPrices[(int) $row->material_id] = (float) $row->unit_price;
            }
        }

        $costPrices = [];
        foreach ($receipt->lines as $line) {
            $materialId = (int) $line->material_id;
            $unit = $poPrices[$materialId] ?? null;
            if ($unit === null || $unit <= 0) {
                $costPrices[$materialId] ??= (float) (DB::connection('erp')->table('materials')
                    ->where('id', $materialId)->value('cost_price') ?? 0);
                $unit = $costPrices[$materialId];
            }
            $qty = (float) ($line->qualified_qty ?? $line->qty);
            $amount += $qty * (float) $unit;
        }

        $amount = round($amount, 2);

        return [
            'date' => $receipt->receipt_date?->toDateString() ?? now()->toDateString(),
            'doc_no' => $receipt->receipt_no,
            'summary' => sprintf('采购入库 %s 暂估入库', $receipt->receipt_no),
            'lines' => [
                $this->line(self::ACC_MATERIAL, $amount, 0, '原材料暂估入库'),
                $this->line(self::ACC_AP, 0, $amount, '暂估应付'),
            ],
        ];
    }

    private function buildShipment(Shipment $shipment): array
    {
        $shipment->loadMissing('lines');
        $amount = round((float) $shipment->lines->sum('cost_amount'), 2);

        if ($amount <= 0) {
            throw new \DomainException('缺少出库成本（物料无标准成本），无法结转销售成本');
        }

        return [
            'date' => $shipment->shipment_date?->toDateString() ?? now()->toDateString(),
            'doc_no' => $shipment->shipment_no,
            'summary' => sprintf('销售出库 %s 结转销售成本', $shipment->shipment_no),
            'lines' => [
                $this->line(self::ACC_COGS, $amount, 0, '主营业务成本'),
                $this->line(self::ACC_FINISHED, 0, $amount, '库存商品出库'),
            ],
        ];
    }

    /* ================= 工具 ================= */

    private function line(string $code, float $debit, float $credit, ?string $summary = null): array
    {
        $this->accountName($code);   // 顺带校验科目存在

        return ['code' => $code, 'debit' => round(max(0, $debit), 2), 'credit' => round(max(0, $credit), 2), 'summary' => $summary];
    }

    private function accountName(string $code): string
    {
        if (! isset($this->accountCache[$code])) {
            $account = GlAccount::where('account_code', $code)->first();
            if (! $account) {
                throw new \DomainException(sprintf('会计科目 %s 不存在，请先到「会计科目」维护或重放 GlDemoSeeder。', $code));
            }
            $this->accountCache[$code] = $account;
        }

        return $this->accountCache[$code]->account_name;
    }

    /**
     * 单据日期所在月份为开放期间则用它，否则落到最新开放期间（跨期记账，摘要标注原单据日期）。
     */
    public function resolvePeriod(string $date): GlPeriod
    {
        $code = substr($date, 0, 7);
        $period = GlPeriod::where('period_code', $code)->where('status', 'open')->first();

        if ($period) {
            return $period;
        }

        $fallback = GlPeriod::where('status', 'open')->orderByDesc('period_code')->first();
        if (! $fallback) {
            throw new \DomainException('没有开放的会计期间，请先在「会计期间」中开启。');
        }

        return $fallback;
    }

    /**
     * 把单据日期夹到期间区间内（早于期间的记在期间首日，晚于期间的记在期间末日）。
     */
    public function clampToPeriod(string $date, GlPeriod $period): string
    {
        $start = $period->start_date?->toDateString() ?? substr($period->period_code, 0, 7) . '-01';
        $end = $period->end_date?->toDateString() ?? Carbon::parse($start)->endOfMonth()->toDateString();

        if ($date < $start) {
            return $start;
        }
        if ($date > $end) {
            return $end;
        }

        return $date;
    }

    public function nextVoucherNo(string $periodCode): string
    {
        $prefix = 'PZ' . str_replace('-', '', $periodCode);
        $seq = GlVoucher::where('period_code', $periodCode)->count() + 1;

        do {
            $no = $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            $exists = GlVoucher::where('voucher_no', $no)->exists();
            $seq++;
        } while ($exists);

        return $no;
    }

    /** 凭证中心用：某类单据的展示行 */
    public function describe(string $type, Model $document): array
    {
        $voucher = $this->existing($type, (int) $document->getKey());

        [$docNo, $date, $amount, $party] = match ($type) {
            self::TYPE_CUSTOMER_INVOICE => [
                $document->invoice_no,
                $document->invoice_date,
                round((float) $document->amount + (float) $document->tax_amount, 2),
                $document->customer?->customer_name,
            ],
            self::TYPE_SUPPLIER_BILL => [
                $document->bill_no,
                $document->bill_date,
                round((float) $document->amount, 2),
                $document->supplier?->supplier_name,
            ],
            self::TYPE_PAYMENT => [
                $document->payment_no,
                $document->paid_at,
                round((float) $document->amount, 2),
                $document->direction === 'in' ? $document->customer?->customer_name : $document->supplier?->supplier_name,
            ],
            self::TYPE_GOODS_RECEIPT => [
                $document->receipt_no,
                $document->receipt_date,
                null,   // 暂估金额按订单价计算，列表显示"—"，以生成的凭证为准
                $document->supplier?->supplier_name,
            ],
            default => [
                $document->shipment_no,
                $document->shipment_date,
                round((float) $document->lines->sum('cost_amount'), 2),
                $document->customer?->customer_name,
            ],
        };

        return [
            'id' => (int) $document->getKey(),
            'doc_no' => $docNo,
            'date' => $date instanceof Carbon ? $date->toDateString() : ($date ? (string) $date : null),
            'party' => $party ?: '—',
            'amount' => $amount,
            'status' => (string) $document->status,
            'voucher' => $voucher,
            'blocked' => $voucher ? null : $this->blockedReason($type, $document),
        ];
    }
}