@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head"><h1>售后与时效报表</h1></div>
<div class="card ec-card mb-3"><div class="card-header">各类型平均处理时长（分钟）</div><div class="card-body"><canvas id="asChart" height="240"></canvas></div></div>
<div class="card ec-card"><div class="table-responsive">
<table class="table table-hover mb-0">
<thead><tr><th>售后类型</th><th>单数</th><th>平均处理时长（分钟）</th></tr></thead>
<tbody>
@forelse ($rows as $row)
<tr><td>{{ ['refund' => '退款', 'return' => '退货退款', 'exchange' => '换货'][$row->type] ?? $row->type }}</td><td>{{ $row->count }}</td><td>{{ $row->avg_minutes ? number_format((float) $row->avg_minutes, 1) : '—' }}</td></tr>
@empty<tr><td colspan="3" class="text-center text-muted py-5">暂无报表数据</td></tr>@endforelse
</tbody></table></div></div>

@push('scripts')
<script src="{{ asset('assets/ec/vendor/chartjs/chart.umd.min.js') }}"></script>
<script>
(function () {
    var rows = @json($rows);
    var labels = { refund: '退款', return: '退货退款', exchange: '换货' };
    new Chart(document.getElementById('asChart'), {
        type: 'bar',
        data: {
            labels: rows.map(function (r) { return labels[r.type] || r.type; }),
            datasets: [{ label: '平均分钟', data: rows.map(function (r) { return Number(r.avg_minutes || 0); }), backgroundColor: '#20a769' }]
        },
        options: { responsive: true }
    });
})();
</script>
@endpush
@endsection
