@extends('ec::layouts.app')
@section('content')
@php
    $statusLabels = ['pending_payment' => '待付款', 'paid' => '待发货', 'shipped' => '已发货', 'completed' => '已完成', 'cancelled' => '已取消'];
@endphp
<div class="ec-page-head d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h1 class="mb-0">客户：{{ $customer->nickname }}</h1>
    <div class="d-inline-flex gap-2">
        <a href="{{ route('ec.customer.edit', $customer->id) }}" class="btn btn-outline-primary btn-sm">编辑资料</a>
        <a href="{{ route('ec.customer.index') }}" class="btn btn-outline-secondary btn-sm">返回列表</a>
    </div>
</div>

<div class="row g-3 mt-1">
    <div class="col-lg-5">
        <div class="card ec-card">
            <div class="card-header">客户资料</div>
            <div class="card-body">
                <div class="ec-detail-row"><div class="ec-detail-label">平台客户号</div><div class="ec-detail-value">{{ $customer->platform_customer_no ?: '—' }}</div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">分组</div><div class="ec-detail-value">{{ $customer->group_name ?: '未分组' }}</div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">累计订单</div><div class="ec-detail-value">{{ $customer->total_orders }}</div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">累计金额</div><div class="ec-detail-value">¥{{ number_format((float) $customer->total_amount, 2) }}</div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">最近下单</div><div class="ec-detail-value">{{ $customer->last_order_at ?: '—' }}</div></div>
            </div>
        </div>

        <div class="card ec-card mt-3"><div class="card-body">
            <h6>调整分组</h6>
            <form method="POST" action="{{ route('ec.customer.update', $customer->id) }}" class="row g-2 align-items-end">
                @csrf @method('PATCH')
                <div class="col-md-8">
                    <select class="form-select" name="group_id">
                        <option value="">未分组</option>
                        @foreach ($groups as $group)
                            <option value="{{ $group->id }}" @selected($customer->group_id == $group->id)>{{ $group->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4"><button class="btn btn-outline-primary btn-sm" type="submit">保存分组</button></div>
            </form>
        </div></div>
    </div>

    <div class="col-lg-7">
        <div class="card ec-card">
            <div class="card-header">关联订单（最近 20 笔）</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>订单号</th><th>店铺</th><th>实付</th><th>状态</th><th>下单时间</th></tr></thead>
                    <tbody>
                    @forelse ($orders as $order)
                        <tr>
                            <td><a href="{{ route('ec.order.show', $order->id) }}">{{ $order->order_no }}</a></td>
                            <td>{{ $order->shop_id }}</td>
                            <td>¥{{ number_format((float) $order->paid_amount, 2) }}</td>
                            <td>{{ $statusLabels[$order->order_status] ?? $order->order_status }}</td>
                            <td>{{ $order->ordered_at ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-5">暂无关联订单</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
