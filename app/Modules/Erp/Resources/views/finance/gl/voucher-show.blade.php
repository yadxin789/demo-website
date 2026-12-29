@extends('erp::layouts.admin')

@section('title', '凭证详情')

@section('content')
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>凭证 {{ $voucher->voucher_no }}</span>
        <div class="d-flex gap-2">
            <a href="{{ route('erp.finance.gl.vouchers') }}" class="btn btn-sm btn-outline-secondary">返回列表</a>
            @can('finance.gl.manage')
                @if ($voucher->status !== 'posted')
                <form method="POST" action="{{ route('erp.finance.gl.vouchers.post', $voucher) }}">
                    @csrf
                    <button class="btn btn-sm btn-primary" @disabled(! $voucher->isBalanced())>过账</button>
                </form>
                @endif
            @endcan
        </div>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-3">
                <div class="text-muted small">凭证号</div>
                <div class="font-monospace">{{ $voucher->voucher_no }}</div>
            </div>
            <div class="col-md-2">
                <div class="text-muted small">凭证日期</div>
                <div>{{ $voucher->voucher_date?->format('Y-m-d') }}</div>
            </div>
            <div class="col-md-2">
                <div class="text-muted small">会计期间</div>
                <div>{{ $voucher->period_code }}</div>
            </div>
            <div class="col-md-3">
                <div class="text-muted small">状态</div>
                <div>
                    <span class="badge bg-{{ $voucher->status === 'posted' ? 'success' : 'warning' }} text-dark">
                        {{ $voucher->status === 'posted' ? '已过账' : '草稿' }}
                    </span>
                </div>
            </div>
            <div class="col-md-2">
                <div class="text-muted small">过账时间</div>
                <div>{{ $voucher->posted_at?->format('Y-m-d H:i') ?: '—' }}</div>
            </div>
            <div class="col-md-12">
                <div class="text-muted small">摘要</div>
                <div>{{ $voucher->summary }}</div>
            </div>
            <div class="col-md-12">
                <div class="text-muted small">来源单据</div>
                <div>
                    @if ($voucher->source_type)
                        @if ($voucher->source_type === \App\Modules\Erp\Services\GlClosingService::SOURCE)
                            <span class="badge bg-warning text-dark me-1">期末结转自动生成</span>
                            会计期间 <span class="font-monospace">{{ $voucher->source_no }}</span>
                            <a href="{{ route('erp.finance.gl.periods') }}" class="small ms-1">查看会计期间</a>
                        @else
                            <span class="badge bg-info text-dark me-1">业务单据自动记账</span>
                            {{ \App\Modules\Erp\Services\GlPostingService::TYPES[$voucher->source_type] ?? $voucher->source_type }}
                            <span class="font-monospace">{{ $voucher->source_no }}</span>
                        @endif
                    @else
                        <span class="badge bg-secondary me-1">手工录入</span>
                        <span class="text-muted">非业务单据生成</span>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">分录明细（共 {{ $voucher->lines->count() }} 条）</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width:60px">行号</th>
                    <th>科目编码</th>
                    <th>科目名称</th>
                    <th>分录摘要</th>
                    <th class="text-end">借方金额</th>
                    <th class="text-end">贷方金额</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($voucher->lines as $line)
                <tr>
                    <td>{{ $line->line_no }}</td>
                    <td class="font-monospace">{{ $line->account_code }}</td>
                    <td>{{ $line->account_name }}</td>
                    <td class="text-muted">{{ $line->summary ?: $voucher->summary }}</td>
                    <td class="text-end">{{ (float) $line->debit > 0 ? number_format((float) $line->debit, 2) : '' }}</td>
                    <td class="text-end">{{ (float) $line->credit > 0 ? number_format((float) $line->credit, 2) : '' }}</td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center text-muted py-4">该凭证没有分录</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="table-light">
                    <th colspan="4" class="text-end">合计</th>
                    <th class="text-end">{{ number_format((float) $voucher->total_debit, 2) }}</th>
                    <th class="text-end">{{ number_format((float) $voucher->total_credit, 2) }}</th>
                </tr>
            </tfoot>
        </table>
    </div>
    <div class="card-footer">
        @if ($voucher->isBalanced())
            <span class="text-success"><i class="fa-solid fa-circle-check me-1"></i>借贷平衡</span>
        @else
            <span class="text-danger"><i class="fa-solid fa-triangle-exclamation me-1"></i>借贷不平衡，不能过账</span>
        @endif
    </div>
</div>
@endsection