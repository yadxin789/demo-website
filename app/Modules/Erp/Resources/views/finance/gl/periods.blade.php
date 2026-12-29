@extends('erp::layouts.admin')

@section('title', '会计期间')

@section('content')
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>会计期间（月结顺序：结转模板 → 期末结转（损益 → 本年利润）→ 结账；结账后该期间不可再录入/过账凭证）</span>
        <div class="d-flex gap-2">
            <a href="{{ route('erp.finance.gl.closing-templates') }}" class="btn btn-sm btn-outline-primary">期末结转模板</a>
            <a href="{{ route('erp.finance.gl.year-end') }}" class="btn btn-sm btn-outline-primary">年度结转</a>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr><th>期间</th><th>开始</th><th>结束</th><th>状态</th><th>期末结转</th><th>结账人</th><th>结账时间</th><th>操作</th></tr>
            </thead>
            <tbody>
                @forelse ($periods as $p)
                @php($closing = $closings[$p->id] ?? null)
                <tr>
                    <td class="font-monospace">{{ $p->period_code }}</td>
                    <td>{{ $p->start_date->format('Y-m-d') }}</td>
                    <td>{{ $p->end_date->format('Y-m-d') }}</td>
                    <td><span class="badge bg-{{ $p->isClosed() ? 'secondary' : 'success' }}">{{ $p->isClosed() ? '已结账' : '开放' }}</span></td>
                    <td>
                        @if ($closing)
                            <a href="{{ route('erp.finance.gl.vouchers.show', $closing) }}" class="font-monospace">{{ $closing->voucher_no }}</a>
                            <span class="badge bg-success ms-1">已结转</span>
                        @elseif ($p->isClosed())
                            <span class="text-muted small">无损益，无需结转</span>
                        @else
                            <span class="text-muted small">未结转</span>
                        @endif
                    </td>
                    <td>{{ $p->closed_by ?? '-' }}</td>
                    <td>{{ $p->closed_at?->format('Y-m-d H:i') ?? '-' }}</td>
                    <td>
                        @can('finance.gl.manage')
                            @if (! $p->isClosed())
                            <div class="d-flex gap-1">
                                <form method="POST" action="{{ route('erp.finance.gl.periods.closing', $p) }}" onsubmit="return confirm('确认期末结转？将把本期损益结转到本年利润。')">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-primary" @disabled($closing !== null)>期末结转</button>
                                </form>
                                <form method="POST" action="{{ route('erp.finance.gl.periods.close', $p) }}" onsubmit="return confirm('确认结账？会先结转损益再封账，之后不可再录入该期间凭证。')">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-danger">结账</button>
                                </form>
                            </div>
                            @else
                            <form method="POST" action="{{ route('erp.finance.gl.periods.reopen', $p) }}" onsubmit="return confirm('确认反结账？将撤销本期结转凭证并重新开放期间。')">
                                @csrf
                                <button class="btn btn-sm btn-outline-secondary">反结账</button>
                            </form>
                            @endif
                        @else
                            <span class="text-muted small">—</span>
                        @endcan
                    </td>
                </tr>
                @empty
                <tr><td colspan="8" class="text-center text-muted py-4">暂无会计期间</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@can('finance.gl.manage')
<div class="card">
    <div class="card-header">新增会计期间</div>
    <div class="card-body">
        <form method="POST" action="{{ route('erp.finance.gl.periods.store') }}" class="row g-3">
            @csrf
            <div class="col-md-3">
                <label class="form-label">期间（YYYY-MM）</label>
                <input name="period_code" class="form-control" required placeholder="{{ now()->format('Y-m') }}" value="{{ now()->format('Y-m') }}">
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button class="btn btn-primary">创建期间</button>
            </div>
        </form>
    </div>
</div>
@endcan
@endsection
