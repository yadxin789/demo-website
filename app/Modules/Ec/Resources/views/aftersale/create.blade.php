@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h1 class="mb-0">登记售后单</h1>
    <a href="{{ route('ec.aftersale.index') }}" class="btn btn-outline-secondary btn-sm">返回售后列表</a>
</div>

<div class="card ec-card mt-3"><div class="card-body">
    <form method="POST" action="{{ route('ec.aftersale.store') }}">
        @csrf
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">原订单</label>
                <select class="form-select" name="order_id" id="order-select" required>
                    <option value="">请选择订单</option>
                    @foreach ($orders as $candidate)
                        <option value="{{ $candidate->id }}" @selected($order && $order->id === $candidate->id)>
                            {{ $candidate->order_no }}（{{ $candidate->buyer_nick }}，实付 {{ $candidate->paid_amount }}）
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">售后类型</label>
                <select class="form-select" name="type" required>
                    @foreach (['refund' => '仅退款', 'return' => '退货退款', 'exchange' => '换货'] as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">关联商品明细（可选）</label>
                <select class="form-select" name="order_item_id">
                    <option value="">— 整单售后 —</option>
                    @foreach ($items as $item)
                        <option value="{{ $item->id }}">{{ $item->title }} × {{ $item->quantity }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">售后金额</label>
                <input type="number" step="0.01" min="0" class="form-control" name="amount" value="{{ $order->paid_amount ?? '' }}">
            </div>
            <div class="col-md-12">
                <label class="form-label">售后原因</label>
                <input class="form-control" name="reason" maxlength="160" placeholder="如：商品破损、漏发、与描述不符">
            </div>
            <div class="col-md-12">
                <label class="form-label">问题说明 / 凭证描述</label>
                <textarea class="form-control" name="evidence" rows="3"></textarea>
            </div>
        </div>
        <div class="mt-4">
            <button class="btn btn-primary" type="submit">提交售后登记</button>
            <span class="text-muted ms-2">演示环境不发起真实平台退款/退货，流程在本地库内闭环。</span>
        </div>
    </form>
</div></div>
@endsection
