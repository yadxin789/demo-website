@extends('erp::layouts.admin')

@section('title', '资产负债表')

@section('content')
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>资产负债表{{ $period ? '（' . $period->period_code . '）' : '' }}</span>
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
            <a href="{{ route('erp.finance.gl.income-statement', ['period' => $period?->period_code]) }}" class="btn btn-sm btn-outline-primary">利润表</a>
        </div>
    </div>
</div>

@unless ($period)
<div class="card"><div class="card-body">
    <div class="alert alert-warning mb-0">还没有会计期间，请先到「会计期间」创建后再查看报表。</div>
</div></div>
@else
<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">资产</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr><th style="width:110px">科目编码</th><th>科目名称</th><th class="text-end">期末余额</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($groups['asset'] as $row)
                        <tr>
                            <td class="font-monospace">{{ $row['code'] }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td class="text-end">{{ number_format($row['amount'], 2) }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="3" class="text-center text-muted py-4">无资产类余额</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr class="table-light">
                            <th colspan="2" class="text-end">资产合计</th>
                            <th class="text-end">{{ number_format($totals['asset'], 2) }}</th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">负债和所有者权益</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr><th style="width:110px">科目编码</th><th>科目名称</th><th class="text-end">期末余额</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($groups['liability'] as $row)
                        <tr>
                            <td class="font-monospace">{{ $row['code'] }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td class="text-end">{{ number_format($row['amount'], 2) }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="3" class="text-center text-muted py-4">无负债类余额</td></tr>
                        @endforelse
                        <tr class="table-light">
                            <th colspan="2" class="text-end">负债合计</th>
                            <th class="text-end">{{ number_format($totals['liability'], 2) }}</th>
                        </tr>
                        @forelse ($groups['equity'] as $row)
                        <tr>
                            <td class="font-monospace">{{ $row['code'] }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td class="text-end">{{ number_format($row['amount'], 2) }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="3" class="text-center text-muted py-4">无所有者权益余额</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr class="table-light">
                            <th colspan="2" class="text-end">所有者权益合计</th>
                            <th class="text-end">{{ number_format($totals['equity'], 2) }}</th>
                        </tr>
                        <tr>
                            <th colspan="2" class="text-end">负债和所有者权益总计</th>
                            <th class="text-end fw-semibold">{{ number_format($totals['liability'] + $totals['equity'], 2) }}</th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="card mt-3">
    <div class="card-footer d-flex justify-content-between flex-wrap gap-2">
        <span class="text-muted small">口径：只统计已过账凭证；收入减成本费用未做结转凭证时计入「本年利润（未结转）」。</span>
        @if (abs($totals['asset'] - $totals['liability'] - $totals['equity']) < 0.005)
            <span class="text-success"><i class="fa-solid fa-circle-check me-1"></i>资产 = 负债 + 所有者权益，报表平衡</span>
        @else
            <span class="text-danger">
                <i class="fa-solid fa-triangle-exclamation me-1"></i>
                不平衡：资产 {{ number_format($totals['asset'], 2) }}，负债权益 {{ number_format($totals['liability'] + $totals['equity'], 2) }}，
                差额 {{ number_format($totals['asset'] - $totals['liability'] - $totals['equity'], 2) }}
            </span>
        @endif
    </div>
</div>
@endunless
@endsection