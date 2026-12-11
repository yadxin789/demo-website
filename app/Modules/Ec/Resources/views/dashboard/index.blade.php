@extends('ec::layouts.app')
@section('title', '仪表盘')
@section('content')
<div class="ec-page-head">
    <div>
        <h1>仪表盘</h1>
        <div class="text-muted small">{{ $roleLabel }} · 仅展示本岗位统计</div>
    </div>
</div>

<div class="row g-3">
    @foreach ($cards as $card)
        <div class="col-6 col-xl-3">
            <div class="card ec-card stat-card h-100">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div class="min-w-0">
                        <div class="text-muted small">{{ $card['label'] }}</div>
                        <div class="ec-stat-value">{{ $card['value'] }}</div>
                    </div>
                    <i class="fa-solid {{ $card['icon'] }} text-{{ $card['tone'] }} fa-2x"></i>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="row g-3 mt-1">
    @foreach ($charts as $chart)
        <div class="col-12 col-xl-6">
            <div class="card ec-card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span class="fw-semibold">{{ $chart['title'] }}</span>
                    <span class="text-muted small">单位：{{ $chart['unit'] }}</span>
                </div>
                <div class="card-body">
                    @php
                        $max = collect($chart['series'])->max('value') ?: 0;
                    @endphp
                    @if (empty($chart['series']))
                        <div class="text-center text-muted py-5">暂无数据</div>
                    @elseif ($chart['type'] === 'column')
                        <div class="ec-chart-columns">
                            @foreach ($chart['series'] as $point)
                                <div class="ec-chart-col">
                                    <div class="ec-chart-col-value">{{ $point['value'] > 0 ? number_format((float) $point['value'], 0) : '' }}</div>
                                    <div class="ec-chart-col-bar" style="height: {{ $max > 0 ? max(6, (float) $point['value'] / $max * 100) : 6 }}%"></div>
                                    <div class="ec-chart-col-label">{{ $point['label'] }}</div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="ec-chart-rank">
                            @foreach ($chart['series'] as $point)
                                <div class="ec-chart-rank-row">
                                    <div class="ec-chart-rank-label" title="{{ $point['label'] }}">{{ $point['label'] }}</div>
                                    <div class="ec-chart-rank-track">
                                        <span style="width: {{ $max > 0 ? max(3, (float) $point['value'] / $max * 100) : 3 }}%"></span>
                                    </div>
                                    <div class="ec-chart-rank-value">{{ number_format((float) $point['value'], 0) }}</div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endforeach
</div>
@endsection
