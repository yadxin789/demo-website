@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h1 class="mb-0">销售报表</h1>
    <a href="{{ route('ec.report.sales.csv') }}" class="btn btn-outline-secondary btn-sm"><i class="fa fa-download me-1"></i>导出 CSV</a>
</div>

<div class="row g-3 mt-1">
    <div class="col-lg-7">
        <div class="card ec-card">
            <div class="card-header">近 7 日销售趋势</div>
            <div class="card-body"><canvas id="trendChart" height="260"></canvas></div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card ec-card">
            <div class="card-header">店铺 GMV 排行</div>
            <div class="card-body"><canvas id="shopChart" height="260"></canvas></div>
        </div>
    </div>
</div>

<div class="card ec-card mt-3"><div class="table-responsive">
<table class="table table-hover mb-0">
<thead><tr><th>店铺</th><th>订单数</th><th>GMV</th><th>异常订单</th></tr></thead>
<tbody>
@forelse ($rows as $row)
<tr><td>{{ $row->shop_name }}</td><td>{{ $row->order_count }}</td><td>¥{{ number_format((float) $row->gmv, 2) }}</td><td>{{ $row->exception_count }}</td></tr>
@empty<tr><td colspan="4" class="text-center text-muted py-5">暂无报表数据</td></tr>@endforelse
</tbody></table></div></div>

@push('scripts')
<script src="{{ asset('assets/ec/vendor/chartjs/chart.umd.min.js') }}"></script>
<script>
(function () {
    var trend = @json($trend);
    var shops = @json($rows);
    new Chart(document.getElementById('trendChart'), {
        type: 'line',
        data: {
            labels: trend.map(function (r) { return r.date; }),
            datasets: [
                { label: 'GMV（¥）', data: trend.map(function (r) { return r.gmv; }), borderColor: '#2f6fed', backgroundColor: 'rgba(47,111,237,.12)', fill: true, yAxisID: 'y' },
                { label: '订单数', data: trend.map(function (r) { return r.order_count; }), borderColor: '#20a769', backgroundColor: 'transparent', yAxisID: 'y1' }
            ]
        },
        options: { responsive: true, scales: { y: { position: 'left' }, y1: { position: 'right', grid: { drawOnChartArea: false } } } } }
    });
    new Chart(document.getElementById('shopChart'), {
        type: 'bar',
        data: {
            labels: shops.map(function (r) { return r.shop_name; }),
            datasets: [{ label: 'GMV（¥）', data: shops.map(function (r) { return Number(r.gmv); }), backgroundColor: '#2f6fed' }]
        },
        options: { responsive: true, indexAxis: 'y' }
    });
})();
</script>
@endpush
@endsection
