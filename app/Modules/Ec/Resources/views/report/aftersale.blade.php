@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head"><h1>售后与时效报表</h1></div>
<div class="card ec-card"><div class="table-responsive">
<table class="table table-hover mb-0">
<thead><tr><th>售后类型</th><th>单数</th><th>平均处理时长（分钟）</th></tr></thead>
<tbody>
@forelse ($rows as $row)
<tr><td>{{ $row->type }}</td><td>{{ $row->count }}</td><td>{{ $row->avg_minutes ? number_format((float) $row->avg_minutes, 1) : '—' }}</td></tr>
@empty<tr><td colspan="3" class="text-center text-muted py-5">暂无报表数据</td></tr>@endforelse
</tbody></table></div></div>
@endsection
