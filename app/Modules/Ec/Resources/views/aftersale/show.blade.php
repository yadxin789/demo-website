@extends('ec::layouts.app')
@section('content')
@php
    $typeLabels = ['refund' => '仅退款', 'return' => '退货退款', 'exchange' => '换货'];
    $statusLabels = ['applied' => '待处理', 'approved' => '已同意', 'rejected' => '已拒绝', 'completed' => '已完成'];
@endphp
<div class="ec-page-head d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h1 class="mb-0">售后详情：{{ $sale->code }}</h1>
    <a href="{{ route('ec.aftersale.index') }}" class="btn btn-outline-secondary btn-sm">返回列表</a>
</div>

<div class="row g-3 mt-1">
    <div class="col-lg-5">
        <div class="card ec-card">
            <div class="card-header">售后信息</div>
            <div class="card-body">
                <div class="ec-detail-row"><div class="ec-detail-label">原订单</div><div class="ec-detail-value">
                    <a href="{{ route('ec.order.show', $sale->order_id) }}">{{ $sale->order_no }}</a>
                </div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">类型</div><div class="ec-detail-value">{{ $typeLabels[$sale->type] ?? $sale->type }}</div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">原因</div><div class="ec-detail-value">{{ $sale->reason ?: '—' }}</div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">状态</div><div class="ec-detail-value">{{ $statusLabels[$sale->status] ?? $sale->status }}</div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">售后金额</div><div class="ec-detail-value">¥{{ number_format((float) $sale->amount, 2) }}</div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">退货物流单号</div><div class="ec-detail-value">{{ $sale->return_tracking_no ?: '—' }}</div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">处理时间</div><div class="ec-detail-value">{{ $sale->handled_at ?: '—' }}</div></div>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card ec-card">
            <div class="card-header">凭证说明</div>
            <div class="card-body">{{ $sale->evidence ?: '—' }}</div>
        </div>

        @if ($canProcess)
            <div class="card ec-card mt-3">
                <div class="card-header">处理售后</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('ec.aftersale.process', $sale->id) }}">
                        @csrf
                        <div class="row g-3">
                            <div class="col-md-5">
                                <label class="form-label">处理决定</label>
                                <select class="form-select" name="decision" required>
                                    @if ($sale->status === 'approved')
                                        <option value="completed">办结（退款/换货完成）</option>
                                    @else
                                        <option value="approved">同意售后</option>
                                        <option value="rejected">拒绝售后</option>
                                    @endif
                                </select>
                            </div>
                            <div class="col-md-7">
                                <label class="form-label">退货物流单号（选填）</label>
                                <input class="form-control" name="return_tracking_no" value="{{ old('return_tracking_no', $sale->return_tracking_no) }}">
                            </div>
                        </div>
                        <div class="mt-3"><button class="btn btn-primary btn-sm" type="submit">提交处理</button></div>
                    </form>
                </div>
            </div>
        @else
            <div class="card ec-card mt-3">
                <div class="card-body text-muted">该售后已办结，不可再处理。</div>
            </div>
        @endif
    </div>
</div>
@endsection
