@extends('ec::layouts.app')

@section('title', '租户概览')

@section('content')
<h1 class="mb-4">租户概览</h1>

<div class="text-muted small mb-3">演示级多租户：库内 <code>tenant_id</code> 数据范围；当前默认租户承载全部演示数据，备用租户用于演示隔离口径。切换后店铺/商品/订单/客户列表仅显示当前租户数据。</div>

<table class="table table-striped">
    <thead>
        <tr>
            <th>编码</th>
            <th>租户名称</th>
            <th>联系人</th>
            <th>套餐</th>
            <th>店铺</th>
            <th>商品</th>
            <th>订单</th>
            <th>客户</th>
            <th>状态</th>
            <th>备注</th>
            <th>操作</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($rows as $row)
            <tr class="{{ $row['id'] === \App\Modules\Ec\Services\TenantContext::currentId() ? 'table-primary' : '' }}">
                <td>{{ $row['code'] }}</td>
                <td>{{ $row['name'] }}</td>
                <td>{{ $row['contact'] }}</td>
                <td>{{ $row['plan'] }}</td>
                <td>{{ $row['shops'] }}</td>
                <td>{{ $row['products'] }}</td>
                <td>{{ $row['orders'] }}</td>
                <td>{{ $row['customers'] }}</td>
                <td><span class="badge bg-success">{{ $row['status'] }}</span></td>
                <td class="text-muted small">{{ $row['remark'] }}</td>
                <td>
                    @if ($row['id'] !== \App\Modules\Ec\Services\TenantContext::currentId())
                        <form method="POST" action="{{ route('ec.console.tenants.switch', $row['id']) }}">
                            @csrf
                            <button class="btn btn-sm btn-outline-primary">切换查看</button>
                        </form>
                    @else
                        <span class="badge bg-primary">当前租户</span>
                    @endif
                </td>
            </tr>
        @endforeach
    </tbody>
</table>
@endsection
