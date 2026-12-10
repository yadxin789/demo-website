@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head"><h1>销售报表</h1></div>
<div class="card ec-card"><div class="table-responsive">
<table class="table table-hover mb-0">
<thead><tr><th>店铺</th><th>订单数</th><th>GMV</th><th>异常订单</th></tr></thead>
<tbody>
@forelse ($rows as $row)
<tr><td>{{ $row->shop_name }}</td><td>{{ $row->order_count }}</td><td>¥{{ number_format((float) $row->gmv, 2) }}</td><td>{{ $row->exception_count }}</td></tr>
@empty<tr><td colspan="4" class="text-center text-muted py-5">暂无报表数据</td></tr>@endforelse
</tbody></table></div></div>
@endsection
