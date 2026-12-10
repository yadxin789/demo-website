@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head"><h1>集成同步（本地模拟）</h1></div>
<div class="card ec-card mb-3">
    <div class="card-body">
        <form method="POST" action="{{ route('ec.integration.sync') }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-4">
                <label class="form-label">店铺</label>
                <select class="form-select" name="shop_id">
                    @foreach ($cursors as $cursor)
                        <option value="{{ $cursor->shop_id }}">{{ $cursor->shop_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">同步对象</label>
                <select class="form-select" name="object_type">
                    <option value="order">订单</option><option value="product">商品</option><option value="inventory">库存</option>
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-primary" type="submit">触发模拟同步</button></div>
        </form>
        <div class="text-muted small mt-2">本系统只写本地同步任务与日志，不访问外部平台、不发起真实 OAuth 或 Webhook。</div>
    </div>
</div>
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card ec-card"><div class="card-header">同步任务</div><div class="table-responsive">
        <table class="table table-hover mb-0"><thead><tr><th>店铺</th><th>对象</th><th>状态</th><th>耗时</th><th>时间</th></tr></thead><tbody>
        @forelse ($tasks as $task)
            <tr><td>{{ $task->shop_name }}</td><td>{{ $task->object_type }}</td><td>{{ $task->status }}</td><td>{{ $task->duration_ms }} ms</td><td>{{ $task->started_at }}</td></tr>
        @empty<tr><td colspan="5" class="text-center text-muted py-5">暂无任务</td></tr>@endforelse
        </tbody></table></div></div>
    </div>
    <div class="col-lg-5">
        <div class="card ec-card"><div class="card-header">同步游标</div><div class="table-responsive">
        <table class="table table-hover mb-0"><thead><tr><th>店铺</th><th>对象</th><th>最近同步</th></tr></thead><tbody>
        @forelse ($cursors as $cursor)
            <tr><td>{{ $cursor->shop_name }}</td><td>{{ $cursor->object_type }}</td><td>{{ $cursor->last_synced_at }}</td></tr>
        @empty<tr><td colspan="3" class="text-center text-muted py-5">暂无游标</td></tr>@endforelse
        </tbody></table></div></div>
    </div>
</div>
@endsection
