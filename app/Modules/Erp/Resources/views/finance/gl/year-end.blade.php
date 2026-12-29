@extends('erp::layouts.admin')

@section('title', '年度结转')

@section('content')
<div class="card mb-3">
    <div class="card-header">年度结转（年结）</div>
    <div class="card-body py-2 small text-muted">
        年结 = 12 月结账之后：把「3103 本年利润」余额转入「3104 未分配利润」，并生成次年 1—12 月会计期间。
        前提是该年度 12 月已完成结账（结账时会先把本期损益结转到本年利润）。
    </div>
</div>

<div class="row g-3">
    @foreach ($rows as $row)
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>{{ $row['year'] }} 年度</span>
                @if ($row['voucher'])
                    <span class="badge bg-success">已年结</span>
                @elseif ($row['can_close'])
                    <span class="badge bg-warning text-dark">可年结</span>
                @else
                    <span class="badge bg-secondary">未就绪</span>
                @endif
            </div>
            <div class="card-body">
                <div class="row text-center g-2 mb-3">
                    <div class="col-4">
                        <div class="text-muted small">12 月期间</div>
                        <div class="fw-semibold">{{ $row['december']?->period_code ?? '—' }}</div>
                        <div class="small {{ $row['december_closed'] ? 'text-success' : 'text-danger' }}">
                            {{ $row['december_closed'] ? '已结账' : '未结账' }}
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="text-muted small">本年利润（3103）</div>
                        <div class="fw-semibold">{{ number_format($row['profit'], 2) }}</div>
                        <div class="small text-muted">贷方为正</div>
                    </div>
                    <div class="col-4">
                        <div class="text-muted small">未分配利润（3104）</div>
                        <div class="fw-semibold">{{ number_format($row['retained'], 2) }}</div>
                        <div class="small text-muted">结转后余额</div>
                    </div>
                </div>

                <ul class="list-unstyled small mb-3">
                    <li>次年（{{ $row['year'] + 1 }}）会计期间：<span class="fw-semibold">{{ $row['next_year_periods'] }}</span> 个</li>
                    <li>年结凭证：
                        @if ($row['voucher'])
                            <a href="{{ route('erp.finance.gl.vouchers.show', $row['voucher']) }}" class="font-monospace">{{ $row['voucher']->voucher_no }}</a>
                            <span class="text-muted">（{{ $row['voucher']->voucher_date->format('Y-m-d') }}）</span>
                        @else
                            <span class="text-muted">尚未生成</span>
                        @endif
                    </li>
                    @if ($row['reason'])
                        <li class="text-danger">{{ $row['reason'] }}</li>
                    @endif
                </ul>

                @can('finance.gl.manage')
                <div class="d-flex gap-2">
                    @if (! $row['voucher'])
                        <form method="POST" action="{{ route('erp.finance.gl.year-end.close') }}" onsubmit="return confirm('确认执行 {{ $row['year'] }} 年度结转？将生成年结凭证并创建 {{ $row['year'] + 1 }} 年度期间。')">
                            @csrf
                            <input type="hidden" name="year" value="{{ $row['year'] }}">
                            <button class="btn btn-sm btn-primary" @disabled(! $row['can_close'])>执行年结</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('erp.finance.gl.year-end.reopen') }}" onsubmit="return confirm('确认反年结？将删除年结凭证，未使用的次年期间会一并删除。')">
                            @csrf
                            <input type="hidden" name="year" value="{{ $row['year'] }}">
                            <button class="btn btn-sm btn-outline-secondary">反年结</button>
                        </form>
                    @endif
                    <a href="{{ route('erp.finance.gl.periods') }}" class="btn btn-sm btn-outline-primary">会计期间</a>
                </div>
                @endcan
            </div>
        </div>
    </div>
    @endforeach
</div>
@endsection