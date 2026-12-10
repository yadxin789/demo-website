@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head"><h1>商品与库存报表</h1></div>
<div class="card ec-card"><div class="table-responsive">
<table class="table table-hover mb-0">
<thead><tr><th>商品</th><th>SKU</th><th>售价</th><th>成本</th><th>库存</th></tr></thead>
<tbody>
@forelse ($rows as $row)
<tr><td>{{ $row->product_name }}</td><td>{{ $row->sku_code }}</td><td>¥{{ number_format((float) $row->sale_price, 2) }}</td><td>¥{{ number_format((float) $row->cost_price, 2) }}</td><td>{{ $row->stock_qty }}</td></tr>
@empty<tr><td colspan="5" class="text-center text-muted py-5">暂无报表数据</td></tr>@endforelse
</tbody></table></div></div>
@endsection
