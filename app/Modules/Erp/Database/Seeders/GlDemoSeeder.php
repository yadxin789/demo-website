<?php

namespace App\Modules\Erp\Database\Seeders;

use App\Modules\Erp\Models\Finance\GlAccount;
use App\Modules\Erp\Models\Finance\GlClosingTemplate;
use App\Modules\Erp\Models\Finance\GlClosingTemplateLine;
use App\Modules\Erp\Models\Finance\GlPeriod;
use App\Modules\Erp\Models\Finance\GlVoucher;
use App\Modules\Erp\Models\Finance\GlVoucherLine;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 总账（GL）演示数据：
 *  - 20 个常用一级科目（资产 / 负债 / 权益 / 收入 / 成本费用）；
 *  - 2026-11（已结账）、2026-12（开放）两个会计期间；
 *  - 6 张凭证：11 月建账期初余额结转、12 月销售/采购/工资/结转成本 4 张已过账，1 张草稿留在待过账。
 *
 * 幂等：科目按编码 updateOrCreate；期间按编码 firstOrCreate；
 * 凭证按凭证号 firstOrCreate，已存在则连同分录一起跳过，可重复执行。
 *
 * 数值口径（报表可直接对平）：
 *  期初  资产 1,420,000 = 负债 270,000 + 权益 1,150,000
 *  12 月 收入 200,000 - 成本费用 180,000 = 利润 20,000
 *  期末  资产 1,536,000 = 负债 366,000 + 权益 1,150,000 + 未结转利润 20,000
 */
class GlDemoSeeder extends Seeder
{
    /** @var array<int, array{0:string,1:string,2:string,3:string,4:string}> */
    private const ACCOUNTS = [
        ['1001', '库存现金', 'asset', 'debit', '出纳现金箱、备用金'],
        ['1002', '银行存款', 'asset', 'debit', '基本户与一般户'],
        ['1122', '应收账款', 'asset', 'debit', '客户赊销应收'],
        ['1123', '预付账款', 'asset', 'debit', '预付供应商货款'],
        ['1231', '坏账准备', 'asset', 'credit', '应收账款备抵科目'],
        ['1403', '原材料', 'asset', 'debit', '电子料、结构件、包材'],
        ['1405', '库存商品', 'asset', 'debit', '产成品库存'],
        ['1601', '固定资产', 'asset', 'debit', '设备、模具、办公资产'],
        ['1602', '累计折旧', 'asset', 'credit', '固定资产备抵科目'],
        ['2202', '应付账款', 'liability', 'credit', '供应商欠款'],
        ['2203', '预收账款', 'liability', 'credit', '客户预付定金'],
        ['2211', '应付职工薪酬', 'liability', 'credit', '工资、社保、公积金'],
        ['2221', '应交税费', 'liability', 'credit', '增值税、附加税、所得税'],
        ['3001', '实收资本', 'equity', 'credit', '股东实缴出资'],
        ['3103', '本年利润', 'equity', 'credit', '年末结转损益'],
        ['3104', '未分配利润', 'equity', 'credit', '年结由本年利润转入'],
        ['4001', '主营业务收入', 'income', 'credit', '整机与配件销售'],
        ['4051', '其他业务收入', 'income', 'credit', '模具费、技术服务费'],
        ['5001', '主营业务成本', 'expense', 'debit', '已售商品成本'],
        ['5101', '销售费用', 'expense', 'debit', '推广、差旅、样机'],
        ['5102', '管理费用', 'expense', 'debit', '人工、房租、办公'],
        ['5103', '财务费用', 'expense', 'debit', '手续费、利息'],
        ['5104', '信用减值损失', 'expense', 'debit', '坏账准备计提'],
        ['5403', '税金及附加', 'expense', 'debit', '城建税、教育费附加'],
        ['5501', '所得税费用', 'expense', 'debit', '季度预缴企业所得税'],
    ];

    /**
     * 期末结转模板演示数据：把"每月都得做、但业务单据带不出来"的结转做成规则。
     *
     * @var array<int, array<string, mixed>>
     */
    private const TEMPLATES = [
        [
            'code' => 'T01',
            'name' => '固定资产折旧计提',
            'frequency' => 'monthly',
            'remark' => '直线法月折旧，设备与模具合计 8,000 元/月',
            'lines' => [
                ['debit' => '5102', 'credit' => '1602', 'basis' => 'fixed', 'source' => null, 'rate' => 0, 'amount' => 8000, 'summary' => '计提本月固定资产折旧'],
            ],
        ],
        [
            'code' => 'T02',
            'name' => '坏账准备计提',
            'frequency' => 'monthly',
            'remark' => '按应收账款期末余额 0.5% 计提',
            'lines' => [
                ['debit' => '5104', 'credit' => '1231', 'basis' => 'balance_rate', 'source' => '1122', 'rate' => 0.5, 'amount' => 0, 'summary' => '按应收余额计提坏账准备'],
            ],
        ],
        [
            'code' => 'T03',
            'name' => '附加税计提',
            'frequency' => 'monthly',
            'remark' => '城建税与教育费附加，按当期销项测算的定额 1,200 元',
            'lines' => [
                ['debit' => '5403', 'credit' => '2221', 'basis' => 'fixed', 'source' => null, 'rate' => 0, 'amount' => 1200, 'summary' => '计提城建税及教育费附加'],
            ],
        ],
        [
            'code' => 'T04',
            'name' => '季度所得税计提',
            'frequency' => 'quarterly',
            'remark' => '按本季主营业务收入 2.5% 预提企业所得税，季度末执行',
            'lines' => [
                ['debit' => '5501', 'credit' => '2221', 'basis' => 'period_rate', 'source' => '4001', 'rate' => 2.5, 'amount' => 0, 'summary' => '按收入预提本季企业所得税'],
            ],
        ],
    ];

    public function run(): void
    {
        $this->seedAccounts();
        $this->seedPeriods();
        $this->seedVouchers();
        $this->seedTemplates();
    }

    private function seedTemplates(): void
    {
        foreach (self::TEMPLATES as $spec) {
            $template = GlClosingTemplate::updateOrCreate(
                ['code' => $spec['code']],
                [
                    'name' => $spec['name'],
                    'frequency' => $spec['frequency'],
                    'is_active' => true,
                    'remark' => $spec['remark'],
                ]
            );

            GlClosingTemplateLine::where('template_id', $template->id)->delete();

            $no = 1;
            foreach ($spec['lines'] as $line) {
                GlClosingTemplateLine::create([
                    'template_id' => $template->id,
                    'line_no' => $no++,
                    'debit_account' => $line['debit'],
                    'credit_account' => $line['credit'],
                    'basis' => $line['basis'],
                    'source_account' => $line['source'],
                    'rate' => $line['rate'],
                    'fixed_amount' => $line['amount'],
                    'summary' => $line['summary'],
                ]);
            }
        }
    }

    private function seedAccounts(): void
    {
        foreach (self::ACCOUNTS as [$code, $name, $type, $direction, $remark]) {
            GlAccount::updateOrCreate(
                ['account_code' => $code],
                [
                    'account_name' => $name,
                    'account_type' => $type,
                    'direction' => $direction,
                    'parent_code' => null,
                    'level' => 1,
                    'is_active' => true,
                    'remark' => $remark,
                ]
            );
        }
    }

    private function seedPeriods(): void
    {
        GlPeriod::firstOrCreate(
            ['period_code' => '2026-11'],
            [
                'start_date' => '2026-11-01',
                'end_date' => '2026-11-30',
                'status' => 'closed',
                'closed_at' => '2026-12-01 09:00:00',
            ]
        );

        GlPeriod::firstOrCreate(
            ['period_code' => '2026-12'],
            [
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
                'status' => 'open',
            ]
        );
    }

    private function seedVouchers(): void
    {
        // 11 月建账：期初余额结转（资产 1,420,000 = 负债 270,000 + 权益 1,150,000）
        $this->voucher('PZ202611001', '2026-11-01', '期初余额结转（2026 年 11 月建账）', 'posted', [
            ['1001', 50000, 0],
            ['1002', 800000, 0],
            ['1403', 120000, 0],
            ['1405', 150000, 0],
            ['1601', 300000, 0],
            ['1602', 0, 70000],
            ['2202', 0, 200000],
            ['3001', 0, 1150000],
        ]);

        // 12 月业务：销售确认收入（含销项税）
        $this->voucher('PZ202612001', '2026-12-05', '销售 AI 语音音箱 500 台，确认收入', 'posted', [
            ['1122', 226000, 0],
            ['4001', 0, 200000],
            ['2221', 0, 26000],
        ]);

        // 12 月业务：原材料入库（未付款）
        $this->voucher('PZ202612002', '2026-12-08', '采购原材料入库，款项未付', 'posted', [
            ['1403', 80000, 0],
            ['2202', 0, 80000],
        ]);

        // 12 月业务：计提工资
        $this->voucher('PZ202612003', '2026-12-20', '计提 2026 年 12 月工资', 'posted', [
            ['5102', 60000, 0],
            ['2211', 0, 60000],
        ]);

        // 12 月业务：结转已售商品成本
        $this->voucher('PZ202612004', '2026-12-25', '结转已售 500 台商品成本', 'posted', [
            ['5001', 120000, 0],
            ['1405', 0, 120000],
        ]);

        // 12 月草稿：留一张未过账凭证，演示"过账"动作与草稿对报表无影响
        $this->voucher('PZ202612005', '2026-12-28', '支付产品手册设计费（待过账）', 'draft', [
            ['5101', 3500, 0],
            ['1002', 0, 3500],
        ]);
    }

    /**
     * @param array<int, array{0:string,1:float,2:float}> $lines [科目编码, 借方, 贷方]
     */
    private function voucher(string $no, string $date, string $summary, string $status, array $lines): void
    {
        if (GlVoucher::query()->where('voucher_no', $no)->exists()) {
            return;
        }

        $periodCode = Carbon::parse($date)->format('Y-m');
        $totalDebit = array_sum(array_column($lines, 1));
        $totalCredit = array_sum(array_column($lines, 2));

        DB::connection('erp')->transaction(function () use ($no, $date, $summary, $status, $lines, $periodCode, $totalDebit, $totalCredit) {
            $voucher = GlVoucher::create([
                'voucher_no' => $no,
                'period_code' => $periodCode,
                'voucher_date' => $date,
                'summary' => $summary,
                'status' => $status,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'posted_by' => null,
                'posted_at' => $status === 'posted' ? Carbon::parse($date)->setTime(17, 30) : null,
            ]);

            foreach ($lines as $i => [$code, $debit, $credit]) {
                GlVoucherLine::create([
                    'voucher_id' => $voucher->id,
                    'line_no' => $i + 1,
                    'account_code' => $code,
                    'account_name' => GlAccount::where('account_code', $code)->value('account_name'),
                    'summary' => null,
                    'debit' => $debit,
                    'credit' => $credit,
                ]);
            }
        });
    }
}