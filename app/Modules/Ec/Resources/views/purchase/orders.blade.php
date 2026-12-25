@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head">
    <h1>采购单</h1>
</div>
<div class="card ec-card mt-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>采购单号</th><th>供应商</th><th>入库仓</th><th>金额</th><th>预计到货</th><th>状态</th><th class="text-end">操作</th></tr></thead>
            <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row->code }}</td>
                    <td>{{ $row->supplier_name }}</td>
                    <td>{{ $row->warehouse_name }}</td>
                    <td>¥{{ number_format((float) $row->total_amount, 2) }}</td>
                    <td>{{ $row->expected_at ?: '—' }}</td>
                    <td>{{ $row->status }}</td>
                    <td class="text-end">
                        @if ($row->status !== 'arrived')
                            <form method="POST" action="{{ route('ec.po.arrive', $row->id) }}" class="d-inline" onsubmit="return confirm('确认到货并入库？')">
                                @csrf
                                <button class="btn btn-sm btn-outline-success" type="submit">到货登记</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-5">暂无采购单</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if (method_exists($rows, 'links'))<div class="card-footer bg-white border-top-0">{{ $rows->links() }}</div>@endif
</div>

<div class="card ec-card mt-3"><div class="card-body">
    <h6>新建采购单</h6>
    <form method="POST" action="{{ route('ec.po.store') }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-md-3">
            <label class="form-label">供应商</label>
            <select class="form-select" name="supplier_id" required>
                <option value="">请选择供应商</option>
                @foreach ($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">入库仓</label>
            <select class="form-select" name="warehouse_id" required>
                <option value="">请选择仓库</option>
                @foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">关联已通过申请</label>
            <select class="form-select" name="request_id">
                <option value="">— 无 —</option>
                @foreach ($pending as $p)<option value="{{ $p->id }}">{{ $p->code }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">SKU</label>
            <select class="form-select" name="sku_id" required>
                <option value="">请选择 SKU</option>
                @foreach ($skus as $sku)<option value="{{ $sku->id }}">{{ $sku->sku_code }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-2"><label class="form-label">数量</label><input type="number" min="1" class="form-control" name="qty" required></div>
        <div class="col-md-2"><label class="form-label">单价</label><input type="number" step="0.01" min="0" class="form-control" name="price" required></div>
        <div class="col-md-3"><label class="form-label">预计到货</label><input type="date" class="form-control" name="expected_at"></div>
        <div class="col-md-12"><button class="btn btn-primary" type="submit">生成采购单</button></div>
    </form>
</div></div>
@endsection
