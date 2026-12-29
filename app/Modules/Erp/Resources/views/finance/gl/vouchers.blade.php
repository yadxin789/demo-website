@extends('erp::layouts.admin')

@section('title', '记账凭证')

@section('content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>记账凭证（共 {{ $vouchers->total() }} 张）</span>
        <div class="d-flex gap-2">
            <form class="d-flex gap-1" method="GET">
                <select name="period" class="form-select form-select-sm">
                    <option value="">全部期间</option>
                    @foreach ($periods as $p)
                        <option value="{{ $p->period_code }}" @selected(request('period') === $p->period_code)>{{ $p->period_code }}</option>
                    @endforeach
                </select>
                <select name="status" class="form-select form-select-sm">
                    <option value="">全部状态</option>
                    <option value="draft" @selected(request('status') === 'draft')>草稿</option>
                    <option value="posted" @selected(request('status') === 'posted')>已过账</option>
                </select>
                <button class="btn btn-sm btn-outline-secondary">筛选</button>
            </form>
            @can('finance.gl.manage')
            <a href="{{ route('erp.finance.gl.vouchers.create') }}" class="btn btn-primary btn-sm">录入凭证</a>
            @endcan
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr><th>凭证号</th><th>日期</th><th>期间</th><th>摘要</th><th class="text-end">借方</th><th class="text-end">贷方</th><th>状态</th><th>操作</th></tr>
            </thead>
            <tbody>
                @forelse ($vouchers as $v)
                <tr>
                    <td class="font-monospace">{{ $v->voucher_no }}</td>
                    <td>{{ $v->voucher_date->format('Y-m-d') }}</td>
                    <td>{{ $v->period_code }}</td>
                    <td>{{ $v->summary }}</td>
                    <td class="text-end">{{ number_format((float) $v->total_debit, 2) }}</td>
                    <td class="text-end">{{ number_format((float) $v->total_credit, 2) }}</td>
                    <td><span class="badge bg-{{ $v->status === 'posted' ? 'success' : 'warning' }} text-dark">{{ $v->status === 'posted' ? '已过账' : '草稿' }}</span></td>
                    <td><a href="{{ route('erp.finance.gl.vouchers.show', $v) }}" class="btn btn-sm btn-outline-primary">详情</a></td>
                </tr>
                @empty
                <tr><td colspan="8" class="text-center text-muted py-4">暂无凭证</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer">{{ $vouchers->links() }}</div>
</div>
@endsection
