@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h1 class="mb-0">审批流引擎</h1>
    <span class="badge bg-primary">待办 {{ $pendingCount }}</span>
</div>

<div class="card ec-card mt-3">
    <div class="card-header">审批实例</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>审批号</th><th>标题</th><th>业务类型</th><th>业务单</th><th>状态</th><th class="text-end">审批操作</th></tr></thead>
            <tbody>
            @forelse ($instances as $row)
                <tr>
                    <td>{{ $row->code }}</td>
                    <td>{{ $row->title }}</td>
                    <td>{{ $row->business_type }}</td>
                    <td>{{ $row->business_id ?: '—' }}</td>
                    <td>{{ $row->status }}</td>
                    <td class="text-end">
                        @if (in_array($row->status, ['submitted', 'processing'], true))
                            <form method="POST" action="{{ route('ec.approval.decide', [$row->id, 'approved']) }}" class="d-inline">@csrf
                                <button class="btn btn-sm btn-outline-success">通过</button>
                            </form>
                            <form method="POST" action="{{ route('ec.approval.decide', [$row->id, 'rejected']) }}" class="d-inline">@csrf
                                <button class="btn btn-sm btn-outline-danger">驳回</button>
                            </form>
                        @else
                            <span class="text-muted">已办结</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-5">暂无审批实例</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if (method_exists($instances, 'links'))<div class="card-footer bg-white border-top-0">{{ $instances->links() }}</div>@endif
</div>

<div class="card ec-card mt-3"><div class="card-body">
    <h6>发起审批</h6>
    <form method="POST" action="{{ route('ec.approval.instance.store') }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-md-3">
            <label class="form-label">业务类型</label>
            <select class="form-select" name="business_type">
                <option value="purchase_request">采购申请</option>
                <option value="price_change">价格变更</option>
                <option value="product_publish">商品发布</option>
                <option value="aftersale">退款售后</option>
                <option value="order_cancel">订单取消</option>
                <option value="inventory_adjust">库存调整</option>
            </select>
        </div>
        <div class="col-md-2"><label class="form-label">业务单 ID（可选）</label><input type="number" class="form-control" name="business_id"></div>
        <div class="col-md-4"><label class="form-label">审批标题</label><input class="form-control" name="title" required maxlength="180"></div>
        <div class="col-md-3"><button class="btn btn-primary" type="submit">提交审批</button></div>
    </form>
</div></div>

<div class="card ec-card mt-3">
    <div class="card-header">流程定义</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>编码</th><th>流程名</th><th>业务类型</th><th>节点链</th><th>状态</th></tr></thead>
            <tbody>
            @forelse ($flows as $flow)
                @php $nodes = json_decode($flow->nodes, true) ?: []; @endphp
                <tr>
                    <td>{{ $flow->code }}</td><td>{{ $flow->name }}</td><td>{{ $flow->business_type }}</td>
                    <td>{{ implode(' → ', $nodes) }}</td><td>{{ $flow->status }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-5">暂无流程定义</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card ec-card mt-3"><div class="card-body">
    <h6>新建审批流程</h6>
    <form method="POST" action="{{ route('ec.approval.flow.store') }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-md-2"><label class="form-label">编码</label><input class="form-control" name="code" required maxlength="64"></div>
        <div class="col-md-3"><label class="form-label">流程名</label><input class="form-control" name="name" required maxlength="160"></div>
        <div class="col-md-3">
            <label class="form-label">业务类型</label>
            <input class="form-control" name="business_type" required maxlength="40" placeholder="purchase_request">
        </div>
        <div class="col-md-4"><label class="form-label">节点链（逗号分隔）</label><input class="form-control" name="node_names" required maxlength="255" placeholder="部门主管, 运营主管"></div>
        <div class="col-md-12"><button class="btn btn-primary" type="submit">保存流程</button></div>
    </form>
</div></div>
@endsection
