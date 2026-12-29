@extends('erp::layouts.admin')

@section('title', '会计期间')

@section('content')
<div class="card mb-3">
    <div class="card-header">会计期间（结账后该期间不可再录入/过账凭证）</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr><th>期间</th><th>开始</th><th>结束</th><th>状态</th><th>结账人</th><th>结账时间</th><th>操作</th></tr>
            </thead>
            <tbody>
                @forelse ($periods as $p)
                <tr>
                    <td class="font-monospace">{{ $p->period_code }}</td>
                    <td>{{ $p->start_date->format('Y-m-d') }}</td>
                    <td>{{ $p->end_date->format('Y-m-d') }}</td>
                    <td><span class="badge bg-{{ $p->isClosed() ? 'secondary' : 'success' }}">{{ $p->isClosed() ? '已结账' : '开放' }}</span></td>
                    <td>{{ $p->closed_by ?? '-' }}</td>
                    <td>{{ $p->closed_at?->format('Y-m-d H:i') ?? '-' }}</td>
                    <td>
                        @if (! $p->isClosed())
                            @can('finance.gl.manage')
                            <form method="POST" action="{{ route('erp.finance.gl.periods.close', $p) }}" class="d-inline" onsubmit="return confirm('确认结账？结账后不可再录入该期间凭证。')">
                                @csrf
                                <button class="btn btn-sm btn-outline-danger">结账</button>
                            </form>
                            @endcan
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="text-center text-muted py-4">暂无会计期间</td></tr>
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
