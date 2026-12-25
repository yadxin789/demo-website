@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head"><h1>包裹打包台</h1></div>

<div class="card ec-card mt-3">
    <div class="card-header">待发货订单</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>订单号</th><th>买家</th><th>实付</th><th class="text-end">生成拣货任务</th></tr></thead>
            <tbody>
            @forelse ($readyOrders as $order)
                <tr>
                    <td>{{ $order->order_no }}</td><td>{{ $order->buyer_nick }}</td>
                    <td>¥{{ number_format((float) $order->paid_amount, 2) }}</td>
                    <td class="text-end">
                        <form method="POST" action="{{ route('ec.picking.store', $order->id) }}" class="d-inline-flex gap-1 align-items-center">
                            @csrf
                            <select class="form-select form-select-sm" name="warehouse_id" style="width:auto">
                                @foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach
                            </select>
                            <button class="btn btn-sm btn-outline-primary" type="submit">拣货</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-center text-muted py-5">暂无可拣货订单</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card ec-card mt-3">
    <div class="card-header">拣货与复核任务</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>任务号</th><th>订单</th><th>状态</th><th class="text-end">操作</th></tr></thead>
            <tbody>
            @forelse ($tasks as $task)
                <tr>
                    <td>{{ $task->code }}</td><td>{{ $task->order_no }}</td><td>{{ $task->status }}</td>
                    <td class="text-end">
                        @if ($task->status === 'pending')
                            <form method="POST" action="{{ route('ec.picking.done', $task->id) }}" class="d-inline">@csrf
                                <button class="btn btn-sm btn-outline-primary">完成拣货</button>
                            </form>
                        @elseif ($task->status === 'collected')
                            <form method="POST" action="{{ route('ec.review', [$task->id, 'passed']) }}" class="d-inline">@csrf
                                <button class="btn btn-sm btn-outline-success">复核通过</button>
                            </form>
                            <form method="POST" action="{{ route('ec.review', [$task->id, 'mismatch']) }}" class="d-inline">@csrf
                                <button class="btn btn-sm btn-outline-danger">标记差异</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-center text-muted py-5">暂无拣货任务</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if (method_exists($tasks, 'links'))<div class="card-footer bg-white border-top-0">{{ $tasks->links() }}</div>@endif
</div>

<div class="card ec-card mt-3"><div class="card-body">
    <h6>生成包裹</h6>
    <form method="POST" action="{{ route('ec.package.store') }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-md-3">
            <label class="form-label">订单</label>
            <select class="form-select" name="order_id" required>
                @foreach ($readyOrders as $o)<option value="{{ $o->id }}">{{ $o->order_no }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">SKU</label>
            <select class="form-select" name="sku_id" required>
                @foreach ($skus as $sku)<option value="{{ $sku->id }}">{{ $sku->sku_code }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-2"><label class="form-label">数量</label><input type="number" min="1" class="form-control" name="qty" required></div>
        <div class="col-md-2"><label class="form-label">重量(kg)</label><input type="number" step="0.01" min="0" class="form-control" name="weight"></div>
        <div class="col-md-2"><button class="btn btn-primary" type="submit">装箱生成包裹</button></div>
    </form>
</div></div>

<div class="card ec-card mt-3">
    <div class="card-header">包裹与发货</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>包裹号</th><th>订单</th><th>物流</th><th>运单号</th><th>状态</th><th class="text-end">发货</th></tr></thead>
            <tbody>
            @forelse ($packages as $pkg)
                <tr>
                    <td>{{ $pkg->code }}</td><td>{{ $pkg->order_no }}</td>
                    <td>{{ $pkg->express_name ?: '—' }}</td><td>{{ $pkg->tracking_no ?: '—' }}</td><td>{{ $pkg->status }}</td>
                    <td class="text-end">
                        @if ($pkg->status === 'packed')
                            <form method="POST" action="{{ route('ec.package.ship', $pkg->id) }}" class="d-inline-flex gap-1 align-items-center">
                                @csrf
                                <select class="form-select form-select-sm" name="express_company_id" required style="width:auto">
                                    @foreach ($expresses as $ex)<option value="{{ $ex->id }}">{{ $ex->name }}</option>@endforeach
                                </select>
                                <input class="form-control form-control-sm" name="tracking_no" placeholder="运单号" required style="width:130px">
                                <button class="btn btn-sm btn-outline-success">发货</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-5">暂无包裹</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if (method_exists($packages, 'links'))<div class="card-footer bg-white border-top-0">{{ $packages->links() }}</div>@endif
</div>

<div class="card ec-card mt-3"><div class="card-body">
    <h6>添加物流公司</h6>
    <form method="POST" action="{{ route('ec.express.store') }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-md-3"><label class="form-label">编码</label><input class="form-control" name="code" required maxlength="64"></div>
        <div class="col-md-4"><label class="form-label">名称</label><input class="form-control" name="name" required maxlength="160"></div>
        <div class="col-md-3"><label class="form-label">轨迹链接（可选）</label><input class="form-control" name="tracking_url" maxlength="255"></div>
        <div class="col-md-2"><button class="btn btn-primary" type="submit">保存</button></div>
    </form>
</div></div>
@endsection
