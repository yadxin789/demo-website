@extends('mes::layouts.app')

@section('title', $title)
@section('sub', $sub)

@section('content')
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <span class="badge text-bg-dark">主角色：{{ $primaryRole ?? '未设置' }}</span>
        @foreach ($roles as $role)
            <span class="badge text-bg-light border">{{ $role }}</span>
        @endforeach
        <span class="badge text-bg-info"><i class="fa-solid fa-sitemap me-1"></i>{{ $scopeLabel }}</span>
        <a class="ms-auto btn btn-sm btn-outline-secondary" href="{{ route('mes.dashboard', ['stay' => 1]) }}">
            <i class="fa-solid fa-table-columns me-1"></i>车间总览
        </a>
    </div>

    <div class="row g-3 mb-4">
        @foreach ($cards as $card)
            <div class="col-12 col-sm-6 col-xl-3">
                <a class="text-decoration-none" href="{{ route($card['route']) }}">
                    <div class="card h-100 border-0 shadow-sm">
                        <div class="card-body d-flex align-items-center gap-3">
                            <div class="rounded-3 d-flex align-items-center justify-content-center text-bg-{{ $card['tone'] }}" style="width:48px;height:48px">
                                <i class="fa-solid {{ $card['icon'] }}"></i>
                            </div>
                            <div>
                                <div class="text-muted small">{{ $card['label'] }}</div>
                                <div class="fs-3 fw-semibold text-dark">{{ $card['value'] }}</div>
                            </div>
                        </div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex align-items-center">
            <strong>我的工单</strong>
            <a class="ms-auto small text-decoration-none" href="{{ route('mes.work-orders.index') }}">全部工单</a>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                <tr>
                    <th>工单</th>
                    <th>产品</th>
                    <th>状态</th>
                    <th>计划量</th>
                    <th>交期</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($orders as $order)
                    <tr>
                        <td><a href="{{ route('mes.work-orders.show', $order) }}">{{ $order->order_no }}</a></td>
                        <td>{{ $order->product?->name ?? '—' }}</td>
                        <td><span class="badge text-bg-secondary">{{ $order->status }}</span></td>
                        <td>{{ rtrim(rtrim(number_format((float) $order->plan_qty, 2, '.', ''), '0'), '.') }}</td>
                        <td>{{ $order->plan_end ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">当前数据范围内没有工单。</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
