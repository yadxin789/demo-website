<?php

declare(strict_types=1);

namespace App\Modules\Erp\Http\Controllers;

use App\Modules\Erp\Models\Finance\GlPeriod;
use App\Modules\Erp\Services\GlYearEndService;
use Illuminate\Http\Request;

/**
 * 年度结转：3103 本年利润 → 3104 未分配利润，并生成次年会计期间。
 */
class GlYearEndController extends Controller
{
    public function __construct(protected GlYearEndService $yearEnd)
    {
    }

    public function index()
    {
        // 年度清单 = 已有期间涉及的所有年度（历史 + 已年结年度）
        $years = GlPeriod::query()
            ->pluck('period_code')
            ->map(fn ($code) => (int) substr($code, 0, 4))
            ->merge($this->yearEnd->closedYears())
            ->unique()->sort()->values();

        $rows = $years->map(fn (int $year) => $this->yearEnd->preview($year))->all();

        // 只有一个年度时，顺便把"下一年度"也列出来，方便演示年结后自动建期间
        if (count($rows) === 1) {
            $rows[] = $this->yearEnd->preview($rows[0]['year'] + 1);
        }

        return view('erp::finance.gl.year-end', compact('rows'));
    }

    public function close(Request $request)
    {
        $year = (int) $request->input('year');

        try {
            $voucher = $this->yearEnd->close($year);
        } catch (\DomainException $e) {
            return back()->with('error', '年结失败：' . $e->getMessage());
        }

        $created = GlPeriod::where('period_code', 'like', ($year + 1) . '-%')->count();

        if (! $voucher) {
            return back()->with('success', sprintf('%d 年度本年利润为 0，无需结转；已确保 %d 年度 %d 个期间存在。', $year, $year + 1, $created));
        }

        return back()->with('success', sprintf(
            '%d 年度已年结：凭证 %s（本年利润 → 未分配利润），并已生成 %d 年度 %d 个会计期间。',
            $year, $voucher->voucher_no, $year + 1, $created
        ));
    }

    public function reopen(Request $request)
    {
        $year = (int) $request->input('year');
        $result = $this->yearEnd->reopen($year);

        $message = sprintf(
            '%d 年度已反年结（%s）；%d 年度期间删除 %d 个',
            $year,
            $result['voucher_deleted'] ? '年结凭证已删除' : '没有年结凭证',
            $year + 1,
            $result['periods_deleted']
        );

        if ($result['periods_kept'] > 0) {
            return back()->with('error', $message . sprintf('，保留 %d 个（已有凭证，不能删除）。', $result['periods_kept']));
        }

        return back()->with('success', $message . '。');
    }
}