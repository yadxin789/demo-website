@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head"><h1>岗位工作台</h1></div>
<div class="row g-3">
    @foreach ([
        ['待发货', $pendingShip, 'fa-truck', 'text-primary'],
        ['已完成订单', $completed, 'fa-circle-check', 'text-success'],
        ['GMV（已付）', '¥' . number_format((float) $gmv, 2), 'fa-sack-dollar', 'text-success'],
        ['待处理售后', $aftersalePending, 'fa-headset', 'text-warning'],
        ['库存预警', $warning, 'fa-triangle-exclamation', 'text-danger'],
        ['同步失败任务', $syncFail, 'fa-plug-circle-xmark', 'text-secondary'],
    ] as $card)
        <div class="col-6 col-lg-4">
            <div class="card ec-card stat-card">
                <div class="d-flex justify-content-between align-items-center">
                    <div><div class="text-muted small">{{ $card[0] }}</div><div class="fs-4 fw-bold">{{ $card[1] }}</div></div>
                    <i class="fa-solid {{ $card[2] }} {{ $card[3] }} fa-2x"></i>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="card ec-card mt-3">
    <div class="card-header">近 7 日已付金额（本地演示）</div>
    <div class="card-body">
        <div class="d-flex align-items-end gap-2" style="height:180px">
            @php $max = $chart->max(fn($x) => $x['value']) ?: 1; @endphp
            @foreach ($chart as $point)
                <div class="flex-fill text-center">
                    <div class="ec-bar" style="height: {{ max(8, (float) $point['value'] / $max * 140) }}px"></div>
                    <div class="small text-muted mt-1">{{ $point['label'] }}</div>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
