@extends('erp::layouts.admin')

@section('title', '试算平衡表')

@section('content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>试算平衡表{{ $period ? '（' . $period->period_code . '）' : '' }}</span>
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
            <a href="{{ route('erp.finance.gl.balance-sheet', ['period' => $period?->period_code]) }}" class="btn btn-sm btn-outline-primary">资产负债表</a>
            <a href="{{ route('erp.finance.gl.income-statement', ['period' => $period?->period_code]) }}" class="btn btn-sm btn-outline-primary">利润表</a>
        </div>
    </div>

    @unless ($period)
    <div class="card-body">
        <div class="alert alert-warning mb-0">还没有会计期间，请先到「会计期间」创建后再查看报表。</div>
    </div>
    @else
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width:110px">科目编码</th>
                    <th>科目名称</th>
                    <th style="width:100px">科目类型</th>
                    <th style="width:100px">余额方向</th>
                    <th class="text-end">期初余额</th>
                    <th class="text-end">本期借方</th>
                    <th class="text-end">本期贷方</th>
                    <th class="text-end">期末余额</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                <tr>
                    <td class="font-monospace">{{ $row['account']->account_code }}</td>
                    <td>{{ $row['account']->account_name }}</td>
                    <td>{{ $row['account']->typeLabel() }}</td>
                    <td>{{ $row['account']->direction === 'debit' ? '借' : '贷' }}</td>
                    <td class="text-end">{{ number_format($row['opening'], 2) }}</td>
                    <td class="text-end">{{ number_format($row['debit'], 2) }}</td>
                    <td class="text-end">{{ number_format($row['credit'], 2) }}</td>
                    <td class="text-end fw-semibold">{{ number_format($row['closing'], 2) }}</td>
                </tr>
                @empty
                <tr><td colspan="8" class="text-center text-muted py-4">该期间没有已过账业务，试算表为空</td></tr>
                @endforelse
            </tbody>
            @if (count($rows))
            <tfoot>
                <tr class="table-light">
                    <th colspan="4" class="text-end">合计</th>
                    <th class="text-end">{{ number_format($sumOpening, 2) }}</th>
                    <th class="text-end">{{ number_format($sumDebit, 2) }}</th>
                    <th class="text-end">{{ number_format($sumCredit, 2) }}</th>
                    <th class="text-end">{{ number_format($sumOpening + $sumDebit - $sumCredit, 2) }}</th>
                </tr>
            </tfoot>
            @endif
        </table>
    </div>
    <div class="card-footer d-flex justify-content-between flex-wrap gap-2">
        <span class="text-muted small">口径：只统计已过账凭证；期初余额 = 本期开始日之前的累计发生额。</span>
        @if (abs($sumDebit - $sumCredit) < 0.005)
            <span class="text-success"><i class="fa-solid fa-circle-check me-1"></i>本期借贷发生额平衡</span>
        @else
            <span class="text-danger"><i class="fa-solid fa-triangle-exclamation me-1"></i>本期借贷发生额不平衡：差额 {{ number_format($sumDebit - $sumCredit, 2) }}</span>
        @endif
    </div>
    @endunless
</div>
@endsection