@extends('erp::layouts.admin')

@section('title', '利润表')

@section('content')
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>利润表{{ $period ? '（' . $period->period_code . '）' : '' }}</span>
        <div class="d-flex gap-2 flex-wrap">
            <form class="d-flex gap-1" method="GET">
                <select name="period" class="form-select form-select-sm" onchange="this.form.submit()">
                    @foreach ($periods as $p)
                        <option value="{{ $p->period_code }}" @selected($period && $period->period_code === $p->period_code)>
                            {{ $p->period_code }}（{{ $p->status === 'closed' ? '已结账' : '开放' }}）
                        </option>
                    @endforeach
                </select>
                <noscript><button class="btn btn-sm btn-outline-secondary">切换</button></noscript>
            </form>
            <a href="{{ route('erp.finance.gl.trial-balance', ['period' => $period?->period_code]) }}" class="btn btn-sm btn-outline-primary">试算平衡</a>
            <a href="{{ route('erp.finance.gl.balance-sheet', ['period' => $period?->period_code]) }}" class="btn btn-sm btn-outline-primary">资产负债表</a>
        </div>
    </div>
</div>

@unless ($period)
<div class="card"><div class="card-body">
    <div class="alert alert-warning mb-0">还没有会计期间，请先到「会计期间」创建后再查看报表。</div>
</div></div>
@else
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr><th style="width:120px">科目编码</th><th>项目</th><th class="text-end">本期金额</th></tr>
            </thead>
            <tbody>
                <tr class="table-light"><th colspan="3">一、营业收入</th></tr>
                @forelse ($income as $row)
                <tr>
                    <td class="font-monospace">{{ $row['account']->account_code }}</td>
                    <td>{{ $row['account']->account_name }}</td>
                    <td class="text-end">{{ number_format($row['amount'], 2) }}</td>
                </tr>
                @empty
                <tr><td colspan="3" class="text-center text-muted py-3">本期没有收入类发生额</td></tr>
                @endforelse
                <tr>
                    <th colspan="2" class="text-end">营业收入合计</th>
                    <th class="text-end">{{ number_format($incomeTotal, 2) }}</th>
                </tr>

                <tr class="table-light"><th colspan="3">二、营业成本及费用</th></tr>
                @forelse ($expense as $row)
                <tr>
                    <td class="font-monospace">{{ $row['account']->account_code }}</td>
                    <td>{{ $row['account']->account_name }}</td>
                    <td class="text-end">{{ number_format($row['amount'], 2) }}</td>
                </tr>
                @empty
                <tr><td colspan="3" class="text-center text-muted py-3">本期没有成本费用类发生额</td></tr>
                @endforelse
                <tr>
                    <th colspan="2" class="text-end">成本费用合计</th>
                    <th class="text-end">{{ number_format($expenseTotal, 2) }}</th>
                </tr>
            </tbody>
            <tfoot>
                <tr class="{{ $incomeTotal - $expenseTotal >= 0 ? 'table-success' : 'table-danger' }}">
                    <th colspan="2" class="text-end">三、本期利润（收入 - 成本费用）</th>
                    <th class="text-end">{{ number_format($incomeTotal - $expenseTotal, 2) }}</th>
                </tr>
            </tfoot>
        </table>
    </div>
    <div class="card-footer text-muted small d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>
            口径：只统计已过账凭证的本期发生额；收入按贷方净额、成本费用按借方净额取数；已排除期末结转凭证。
        </span>
        @if ($period)
            @if ($closing)
            <span>
                期末结转：<a href="{{ route('erp.finance.gl.vouchers.show', $closing) }}" class="font-monospace">{{ $closing->voucher_no }}</a>
                已结转至本年利润（3103）
            </span>
            @else
            <span>期末结转：本期损益尚未结转到本年利润（{{ $period->isClosed() ? '期间已结账但无损益发生额' : '开放期间，可到「会计期间」执行期末结转' }}）</span>
            @endif
        @endif
    </div>
</div>
@endunless
@endsection