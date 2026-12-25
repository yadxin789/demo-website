@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head"><h1>商品与库存报表</h1></div>
<div class="card ec-card mb-3"><div class="card-header">SKU 库存分布（前 20）</div><div class="card-body"><canvas id="stockChart" height="240"></canvas></div></div>
<div class="card ec-card"><div class="table-responsive">
<table class="table table-hover mb-0">
<thead><tr><th>商品</th><th>SKU</th><th>售价</th><th>成本</th><th>库存</th></tr></thead>
<tbody>
@forelse ($rows as $row)
<tr><td>{{ $row->product_name }}</td><td>{{ $row->sku_code }}</td><td>¥{{ number_format((float) $row->sale_price, 2) }}</td><td>¥{{ number_format((float) $row->cost_price, 2) }}</td><td>{{ $row->stock_qty }}</td></tr>
@empty<tr><td colspan="5" class="text-center text-muted py-5">暂无报表数据</td></tr>@endforelse
</tbody></table></div></div>

@push('scripts')
<script src="{{ asset('assets/ec/vendor/chartjs/chart.umd.min.js') }}"></script>
<script>
(function () {
    var rows = @json($rows);
    new Chart(document.getElementById('stockChart'), {
        type: 'bar',
        data: {
            labels: rows.map(function (r) { return r.sku_code; }),
            datasets: [{ label: '库存', data: rows.map(function (r) { return Number(r.stock_qty); }), backgroundColor: '#2f6fed' }]
        },
        options: { responsive: true, indexAxis: 'y' }
    });
})();
</script>
@endpush
@endsection
