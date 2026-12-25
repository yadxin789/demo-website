@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h1 class="mb-0">库存调整</h1>
    <a href="{{ route('ec.inventory.index') }}" class="btn btn-outline-secondary btn-sm">返回台账</a>
</div>
<div class="card ec-card mt-3"><div class="card-body">
    <form method="POST" action="{{ route('ec.inventory.adjust.store') }}">
        @csrf
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">SKU</label>
                <select class="form-select" name="sku_id" required>
                    <option value="">请选择 SKU</option>
                    @foreach ($skus as $sku)
                        <option value="{{ $sku->id }}">{{ $sku->sku_code }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">仓库</label>
                <select class="form-select" name="warehouse_id" required>
                    <option value="">请选择仓库</option>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">单据类型</label>
                <select class="form-select" name="type" required>
                    <option value="inbound">入库</option>
                    <option value="outbound">出库</option>
                    <option value="adjust">盘点调整</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">数量</label>
                <input class="form-control" name="quantity" type="number" min="1" required>
            </div>
            <div class="col-md-12">
                <label class="form-label">备注</label>
                <input class="form-control" name="remark" maxlength="255">
            </div>
        </div>
        <div class="mt-4"><button class="btn btn-primary" type="submit">提交入账</button></div>
    </form>
</div></div>
@endsection
