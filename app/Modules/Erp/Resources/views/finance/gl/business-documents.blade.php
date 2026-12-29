@extends('erp::layouts.admin')

@section('title', '业务凭证中心')

@section('content')
<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-body">
                <div class="text-muted small">业务单据（近 50 条/类）</div>
                <div class="fs-3 fw-semibold">{{ $stats['total'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-body">
                <div class="text-muted small">已生成凭证</div>
                <div class="fs-3 fw-semibold text-success">{{ $stats['posted'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-body d-flex justify-content-between align-items-start">
                <div>
                    <div class="text-muted small">待生成</div>
                    <div class="fs-3 fw-semibold text-warning">{{ $stats['pending'] }}</div>
                </div>
                @can('finance.gl.manage')
                <form method="POST" action="{{ route('erp.finance.gl.business-documents.post-all') }}">
                    @csrf
                    <button class="btn btn-sm btn-primary">一键补齐</button>
                </form>
                @endcan
            </div>
        </div>
    </div>
</div>

<div class="alert alert-light border small mb-3">
    <i class="fa-solid fa-circle-info me-1"></i>
    自动记账口径：客户发票 借 应收账款 / 贷 主营业务收入 + 应交税费；供应商账单 借 原材料 / 贷 应付账款；
    收款 借 银行存款 / 贷 应收账款，付款相反；采购入库（质检合格）借 原材料 / 贷 应付账款（暂估）；
    销售出库 借 主营业务成本 / 贷 库存商品（按出库时点标准成本）。
    单据月份已结账或未建期间时，凭证落到最新开放期间，并在摘要标注原始单据日期。
</div>

@foreach ($groups as $type => $group)
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>{{ $group['label'] }}（{{ count($group['rows']) }} 条）</span>
        <span class="text-muted small">类型键：{{ $type }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>单据号</th>
                    <th style="width:110px">单据日期</th>
                    <th>往来单位</th>
                    <th class="text-end" style="width:130px">金额</th>
                    <th style="width:110px">单据状态</th>
                    <th>总账凭证</th>
                    <th style="width:120px">操作</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($group['rows'] as $row)
                <tr>
                    <td class="font-monospace">{{ $row['doc_no'] }}</td>
                    <td>{{ $row['date'] ?: '—' }}</td>
                    <td>{{ $row['party'] }}</td>
                    <td class="text-end">{{ $row['amount'] === null ? '—' : number_format($row['amount'], 2) }}</td>
                    <td><span class="badge bg-secondary">{{ $row['status'] ?: '—' }}</span></td>
                    <td>
                        @if ($row['voucher'])
                            <a href="{{ route('erp.finance.gl.vouchers.show', $row['voucher']) }}" class="font-monospace">{{ $row['voucher']->voucher_no }}</a>
                            <span class="badge bg-success ms-1">已过账</span>
                        @elseif ($row['blocked'])
                            <span class="text-muted small">{{ $row['blocked'] }}</span>
                        @else
                            <span class="text-warning small">待生成</span>
                        @endif
                    </td>
                    <td>
                        @if (! $row['voucher'])
                            @can('finance.gl.manage')
                            <form method="POST" action="{{ route('erp.finance.gl.business-documents.post', ['type' => $type, 'id' => $row['id']]) }}">
                                @csrf
                                <button class="btn btn-sm btn-outline-primary" @disabled((bool) $row['blocked'])>生成凭证</button>
                            </form>
                            @endcan
                        @else
                            <span class="text-muted small">—</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="text-center text-muted py-4">该类暂无单据</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endforeach
@endsection