@extends('ec::layouts.app')
@section('content')
@php
    $statusLabels = [
        'pending_payment' => '待付款', 'paid' => '待发货', 'shipped' => '已发货',
        'completed' => '已完成', 'cancelled' => '已取消',
    ];
    $paymentLabels = ['unpaid' => '未支付', 'paid' => '已支付', 'refunded' => '已退款', 'none' => '无'];
    $statusLabel = $statusLabels[$order->order_status] ?? $order->order_status;
@endphp
<div class="ec-page-head d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h1 class="mb-0">订单详情：{{ $order->order_no }}</h1>
    <div class="d-inline-flex gap-2">
        @if ($canOperate && $order->order_status === 'pending_payment')
            <form method="POST" action="{{ route('ec.order.pay', $order->id) }}" class="d-inline">
                @csrf
                <button class="btn btn-sm btn-outline-success" type="submit">确认收款</button>
            </form>
        @endif
        @if ($canOperate && in_array($order->order_status, ['pending_payment', 'paid'], true))
            <form method="POST" action="{{ route('ec.order.cancel', $order->id) }}" class="d-inline" onsubmit="return confirm('确认取消该订单？')">
                @csrf
                <button class="btn btn-sm btn-outline-warning" type="submit">取消订单</button>
            </form>
        @endif
        <a href="{{ route('ec.aftersale.create', ['order' => $order->id]) }}" class="btn btn-outline-primary btn-sm">登记售后</a>
        <form method="POST" action="{{ route('ec.order.exception', $order->id) }}" class="d-inline">
            @csrf
            <button class="btn btn-sm {{ $order->exception_flag ? 'btn-outline-secondary' : 'btn-outline-danger' }}" type="submit">
                {{ $order->exception_flag ? '取消异常标记' : '标记异常' }}
            </button>
        </form>
        <a href="{{ route('ec.order.index') }}" class="btn btn-outline-secondary btn-sm">返回列表</a>
    </div>
</div>

<div class="row g-3 mt-1">
    <div class="col-lg-5">
        <div class="card ec-card">
            <div class="card-header">订单信息</div>
            <div class="card-body">
                <div class="ec-detail-row"><div class="ec-detail-label">平台单号</div><div class="ec-detail-value">{{ $order->platform_order_no ?: '—' }}</div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">店铺</div><div class="ec-detail-value">{{ $order->shop_name }}</div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">买家</div><div class="ec-detail-value">{{ $order->buyer_nick }}</div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">实付金额</div><div class="ec-detail-value">{{ $order->currency ?: 'CNY' }} {{ number_format((float) $order->paid_amount, 2) }}@if (! empty($order->local_amount) && (float) $order->local_amount !== (float) $order->paid_amount)<span class="text-muted ms-2">≈ ¥{{ number_format((float) $order->local_amount, 2) }}（汇率 {{ $order->exchange_rate ?? 1 }}）</span>@endif</div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">订单状态</div><div class="ec-detail-value">{{ $statusLabel }}@if ($order->exception_flag) <span class="badge bg-danger ms-1">异常</span> @endif</div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">支付状态</div><div class="ec-detail-value">{{ $paymentLabels[$order->payment_status] ?? $order->payment_status }}</div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">下单时间</div><div class="ec-detail-value">{{ $order->ordered_at ?: '—' }}</div></div>
            </div>
        </div>

        <div class="card ec-card mt-3">
            <div class="card-header">收货地址</div>
            <div class="card-body">
                @if ($address)
                    <div class="ec-detail-row"><div class="ec-detail-label">收货人</div><div class="ec-detail-value">{{ $address->recipient ?: '—' }} {{ $address->phone ?: '' }}</div></div>
                    <div class="ec-detail-row"><div class="ec-detail-label">地址</div><div class="ec-detail-value">{{ trim(($address->province ?? '') . ($address->city ?? '') . ($address->district ?? '') . ($address->address ?? '')) ?: '—' }}</div></div>
                @else
                    <span class="text-muted">无地址信息</span>
                @endif
            </div>
        </div>

        <div class="card ec-card mt-3">
            <div class="card-header">支付信息</div>
            <div class="card-body">
                @if ($payment)
                    <div class="ec-detail-row"><div class="ec-detail-label">支付渠道</div><div class="ec-detail-value">{{ $payment->channel ?: '—' }}</div></div>
                    <div class="ec-detail-row"><div class="ec-detail-label">交易号</div><div class="ec-detail-value">{{ $payment->transaction_no ?: '—' }}</div></div>
                    <div class="ec-detail-row"><div class="ec-detail-label">支付金额</div><div class="ec-detail-value">¥{{ number_format((float) $payment->amount, 2) }}</div></div>
                    <div class="ec-detail-row"><div class="ec-detail-label">支付时间</div><div class="ec-detail-value">{{ $payment->paid_at ?: '—' }}</div></div>
                @else
                    <span class="text-muted">无支付记录</span>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card ec-card">
            <div class="card-header">商品明细</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>商品</th><th>规格</th><th>单价</th><th>数量</th><th>小计</th></tr></thead>
                    <tbody>
                    @forelse ($items as $item)
                        @php $spec = $item->specs ? json_decode($item->specs, true) : null; @endphp
                        <tr>
                            <td>{{ $item->title }}</td>
                            <td>{{ is_array($spec) ? implode(' / ', array_values($spec)) : ($spec ?: '—') }}</td>
                            <td>¥{{ number_format((float) $item->price, 2) }}</td>
                            <td>{{ $item->quantity }}</td>
                            <td>¥{{ number_format((float) $item->subtotal, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-5">暂无商品明细</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card ec-card mt-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>优惠明细</span>
                @if ($canPromote)
                    <form method="POST" action="{{ route('ec.promotion.trial', $order->id) }}" class="d-inline">
                        @csrf
                        <button class="btn btn-sm btn-outline-primary" type="submit">重新试算优惠</button>
                    </form>
                @endif
            </div>
            <div class="card-body">
                @php
                    $discountTypes = ['promotion' => '促销活动', 'coupon' => '优惠券', 'price_rule' => '定价规则'];
                @endphp
                @forelse ($discounts as $discount)
                    <div class="d-flex justify-content-between border-bottom py-2">
                        <div>
                            <span class="badge bg-light text-dark me-1">{{ $discountTypes[$discount->source_type] ?? $discount->source_type }}</span>
                            {{ $discount->source_name }}
                            @php $detail = $discount->detail ? json_decode($discount->detail, true) : []; @endphp
                            @if (! empty($detail['rule']))<span class="text-muted small ms-1">{{ $detail['rule'] }}</span>@endif
                        </div>
                        <div class="text-danger">-¥{{ number_format((float) $discount->discount_amount, 2) }}</div>
                    </div>
                @empty
                    <div class="text-muted mb-2">暂无优惠明细，可由有权限岗位执行试算</div>
                @endforelse
                @if ($discounts->isNotEmpty())
                    <div class="d-flex justify-content-between pt-2 fw-bold">
                        <span>优惠合计</span><span class="text-danger">-¥{{ number_format((float) $order->discount, 2) }}</span>
                    </div>
                @endif
            </div>
        </div>

        <div class="card ec-card mt-3">
            <div class="card-header">履约发货</div>
            <div class="card-body">
                @if ($fulfillment)
                    <div class="ec-detail-row"><div class="ec-detail-label">履约状态</div><div class="ec-detail-value">{{ $fulfillment->status }}</div></div>
                    <div class="ec-detail-row"><div class="ec-detail-label">物流公司</div><div class="ec-detail-value">{{ $fulfillment->logistics_company ?: '—' }}</div></div>
                    <div class="ec-detail-row"><div class="ec-detail-label">物流单号</div><div class="ec-detail-value">{{ $fulfillment->tracking_no ?: '—' }}</div></div>
                    <div class="ec-detail-row"><div class="ec-detail-label">发货时间</div><div class="ec-detail-value">{{ $fulfillment->shipped_at ?: '—' }}</div></div>
                    @if (! empty($tracks))
                        <div class="mt-3">
                            <div class="text-muted small mb-2">物流轨迹（本地模拟）</div>
                            <ul class="list-unstyled mb-0">
                                @foreach ($tracks as $track)
                                    <li class="border-start ps-3 pb-2">
                                        <div class="text-muted small">{{ $track['time'] }}</div>
                                        <div>{{ $track['description'] }}</div>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                @else
                    <span class="text-muted">尚未生成履约单</span>
                @endif

                @if ($canShip)
                    <form method="POST" action="{{ route('ec.order.fulfillment', $order->id) }}" class="mt-3">
                        @csrf
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">发货仓库</label>
                                <select class="form-select" name="warehouse_id" required>
                                    <option value="">请选择仓库</option>
                                    @foreach ($warehouses as $warehouse)
                                        <option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">物流公司</label>
                                <input class="form-control" name="logistics_company" required placeholder="如：顺丰速运">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">物流单号</label>
                                <input class="form-control" name="tracking_no" required>
                            </div>
                        </div>
                        <div class="mt-3"><button class="btn btn-primary btn-sm" type="submit">提交发货</button></div>
                    </form>
                @endif
            </div>
        </div>

        <div class="card ec-card mt-3">
            <div class="card-header">订单备注</div>
            <div class="card-body">
                @php $notes = $logs->where('action_type', 'note'); @endphp
                @forelse ($notes as $note)
                    <div class="border-start ps-3 pb-2">
                        <div class="text-muted small">{{ $note->created_at }}</div>
                        <div>{{ $note->remark }}</div>
                    </div>
                @empty
                    <div class="text-muted mb-2">暂无备注</div>
                @endforelse
                @if ($canOperate)
                    <form method="POST" action="{{ route('ec.order.note', $order->id) }}" class="row g-2 align-items-end mt-2">
                        @csrf
                        <div class="col-md-9"><textarea class="form-control" name="note" rows="2" maxlength="500" required placeholder="填写内部备注，仅运营可见"></textarea></div>
                        <div class="col-md-3"><button class="btn btn-outline-primary btn-sm" type="submit">保存备注</button></div>
                    </form>
                @endif
            </div>
        </div>

        <div class="card ec-card mt-3">
            <div class="card-header">状态流转</div>
            <div class="card-body">
                <ul class="list-unstyled mb-0">
                    @forelse ($logs->where('action_type', '!=', 'note') as $log)
                        <li class="border-start ps-3 pb-3">
                            <div><strong>{{ $statusLabels[$log->status] ?? $log->status }}</strong> <span class="text-muted">{{ $log->created_at }}</span></div>
                            <div class="text-muted small">{{ $log->remark ?: $log->action_type }}</div>
                        </li>
                    @empty
                        <li class="text-muted">暂无流转记录</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</div>
@endsection
