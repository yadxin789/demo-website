@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head">
    <h1>采购申请</h1>
</div>
<div class="card ec-card mt-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>申请号</th><th>SKU</th><th>供应商</th><th>数量</th><th>原因</th><th>状态</th><th class="text-end">操作</th></tr></thead>
            <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row->code }}</td>
                    <td>{{ $row->sku_code }}</td>
                    <td>{{ $row->supplier_name ?: '—' }}</td>
                    <td>{{ $row->qty }}</td>
                    <td>{{ $row->reason ?: '—' }}</td>
                    <td>{{ $row->status }}</td>
                    <td class="text-end">
                        @if ($row->status === 'draft')
                            <form method="POST" action="{{ route('ec.request.approve', [$row->id, 'submit']) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-primary">提交</button></form>
                        @endif
                        @if (in_array($row->status, ['draft', 'submitted'], true))
                            <form method="POST" action="{{ route('ec.request.approve', [$row->id, 'approved']) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-success">通过</button></form>
                            <form method="POST" action="{{ route('ec.request.approve', [$row->id, 'rejected']) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-danger">驳回</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-5">暂无采购申请</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if (method_exists($rows, 'links'))<div class="card-footer bg-white border-top-0">{{ $rows->links() }}</div>@endif
</div>

<div class="card ec-card mt-3"><div class="card-body">
    <h6>新建采购申请</h6>
    <form method="POST" action="{{ route('ec.request.store') }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-md-3">
            <label class="form-label">SKU</label>
            <select class="form-select" name="sku_id" required>
                <option value="">请选择 SKU</option>
                @foreach ($skus as $sku)<option value="{{ $sku->id }}">{{ $sku->sku_code }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">供应商（可选）</label>
            <select class="form-select" name="supplier_id">
                <option value="">— 暂不指定 —</option>
                @foreach ($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-2"><label class="form-label">数量</label><input type="number" min="1" class="form-control" name="qty" required></div>
        <div class="col-md-4"><label class="form-label">补货原因</label><input class="form-control" name="reason" maxlength="160"></div>
        <div class="col-md-12"><button class="btn btn-primary" type="submit">保存申请</button></div>
    </form>
</div></div>
@endsection
