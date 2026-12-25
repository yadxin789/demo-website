@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head"><h1>促销规则引擎</h1></div>

<div class="card ec-card mt-3">
    <div class="card-header">促销活动</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>编码</th><th>活动</th><th>类型</th><th>优先级</th><th>时间窗</th><th>状态</th><th class="text-end">操作</th></tr></thead>
            <tbody>
            @forelse ($promotions as $row)
                <tr>
                    <td>{{ $row->code }}</td><td>{{ $row->name }}</td><td>{{ $row->type }}</td>
                    <td>{{ $row->priority }}</td>
                    <td>{{ optional($row->start_at)->format('Y-m-d') }} ~ {{ optional($row->end_at)->format('Y-m-d') }}</td>
                    <td>{{ $row->status }}</td>
                    <td class="text-end">
                        <form method="POST" action="{{ route('ec.promotion.toggle', $row->id) }}" class="d-inline">@csrf
                            <button class="btn btn-sm btn-outline-secondary">{{ $row->status === 'active' ? '停用' : '启用' }}</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-5">暂无活动</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if (method_exists($promotions, 'links'))<div class="card-footer bg-white border-top-0">{{ $promotions->links() }}</div>@endif
</div>

<div class="card ec-card mt-3"><div class="card-body">
    <h6>新建促销活动</h6>
    <form method="POST" action="{{ route('ec.promotion.store') }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-md-2"><label class="form-label">编码</label><input class="form-control" name="code" required maxlength="64"></div>
        <div class="col-md-3"><label class="form-label">名称</label><input class="form-control" name="name" required maxlength="160"></div>
        <div class="col-md-2">
            <label class="form-label">类型</label>
            <select class="form-select" name="type">
                <option value="full_reduction">满减</option><option value="discount">折扣</option>
                <option value="free_shipping">包邮</option><option value="gift">赠品</option>
            </select>
        </div>
        <div class="col-md-2"><label class="form-label">满减门槛</label><input type="number" step="0.01" min="0" class="form-control" name="threshold"></div>
        <div class="col-md-2"><label class="form-label">优惠金额</label><input type="number" step="0.01" min="0" class="form-control" name="discount_amount"></div>
        <div class="col-md-1"><label class="form-label">优先级</label><input type="number" min="0" class="form-control" name="priority" value="0"></div>
        <div class="col-md-3"><label class="form-label">开始时间</label><input type="date" class="form-control" name="start_at"></div>
        <div class="col-md-3"><label class="form-label">结束时间</label><input type="date" class="form-control" name="end_at"></div>
        <div class="col-md-3">
            <label class="form-label">状态</label>
            <select class="form-select" name="status"><option value="active">启用</option><option value="disabled">停用</option></select>
        </div>
        <div class="col-md-12"><button class="btn btn-primary" type="submit">保存活动</button></div>
    </form>
</div></div>

<div class="card ec-card mt-3">
    <div class="card-header">优惠券</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>编码</th><th>券名</th><th>类型</th><th>面值/折扣</th><th>门槛</th><th>已领/总量</th><th>状态</th><th class="text-end">操作</th></tr></thead>
            <tbody>
            @forelse ($coupons as $row)
                <tr>
                    <td>{{ $row->code }}</td><td>{{ $row->name }}</td><td>{{ $row->type }}</td>
                    <td>{{ $row->value }}</td><td>{{ $row->threshold }}</td>
                    <td>{{ $row->used_qty }}/{{ $row->total_qty }}</td><td>{{ $row->status }}</td>
                    <td class="text-end">
                        <form method="POST" action="{{ route('ec.coupon.toggle', $row->id) }}" class="d-inline">@csrf
                            <button class="btn btn-sm btn-outline-secondary">{{ $row->status === 'active' ? '停用' : '启用' }}</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted py-5">暂无优惠券</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if (method_exists($coupons, 'links'))<div class="card-footer bg-white border-top-0">{{ $coupons->links() }}</div>@endif
</div>

<div class="card ec-card mt-3"><div class="card-body">
    <h6>新建优惠券</h6>
    <form method="POST" action="{{ route('ec.coupon.store') }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-md-2"><label class="form-label">编码</label><input class="form-control" name="code" required maxlength="64"></div>
        <div class="col-md-3"><label class="form-label">券名</label><input class="form-control" name="name" required maxlength="160"></div>
        <div class="col-md-2">
            <label class="form-label">类型</label>
            <select class="form-select" name="type"><option value="amount">面额</option><option value="discount">折扣</option></select>
        </div>
        <div class="col-md-2"><label class="form-label">面值/折扣</label><input type="number" step="0.01" min="0" class="form-control" name="value" required></div>
        <div class="col-md-2"><label class="form-label">使用门槛</label><input type="number" step="0.01" min="0" class="form-control" name="threshold"></div>
        <div class="col-md-1"><label class="form-label">总量</label><input type="number" min="0" class="form-control" name="total_qty" value="0"></div>
        <div class="col-md-3"><label class="form-label">开始时间</label><input type="date" class="form-control" name="start_at"></div>
        <div class="col-md-3"><label class="form-label">结束时间</label><input type="date" class="form-control" name="end_at"></div>
        <div class="col-md-3">
            <label class="form-label">状态</label>
            <select class="form-select" name="status"><option value="active">启用</option><option value="disabled">停用</option></select>
        </div>
        <div class="col-md-12"><button class="btn btn-primary" type="submit">保存优惠券</button></div>
    </form>
</div></div>

<div class="card ec-card mt-3">
    <div class="card-header">定价规则</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>编码</th><th>规则名</th><th>适用对象</th><th>条件</th><th>动作</th><th>优先级</th><th>状态</th></tr></thead>
            <tbody>
            @forelse ($rules as $row)
                @php $condition = json_decode($row->condition, true); $action = json_decode($row->action, true); @endphp
                <tr>
                    <td>{{ $row->code }}</td><td>{{ $row->name }}</td><td>{{ $row->target }}</td>
                    <td>{{ $condition['text'] ?? '—' }}</td><td>{{ $action['text'] ?? '—' }}</td>
                    <td>{{ $row->priority }}</td><td>{{ $row->status }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-5">暂无定价规则</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card ec-card mt-3"><div class="card-body">
    <h6>新建定价规则</h6>
    <form method="POST" action="{{ route('ec.rule.store') }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-md-2"><label class="form-label">编码</label><input class="form-control" name="code" required maxlength="64"></div>
        <div class="col-md-3"><label class="form-label">规则名</label><input class="form-control" name="name" required maxlength="160"></div>
        <div class="col-md-2">
            <label class="form-label">适用对象</label>
            <select class="form-select" name="target">
                <option value="category">分类</option><option value="brand">品牌</option><option value="amount">金额段</option>
            </select>
        </div>
        <div class="col-md-2"><label class="form-label">条件描述</label><input class="form-control" name="condition" maxlength="255"></div>
        <div class="col-md-2"><label class="form-label">动作描述</label><input class="form-control" name="action" maxlength="255"></div>
        <div class="col-md-1"><label class="form-label">优先级</label><input type="number" min="0" class="form-control" name="priority" value="0"></div>
        <div class="col-md-12"><button class="btn btn-primary" type="submit">保存规则</button></div>
    </form>
</div></div>
@endsection
