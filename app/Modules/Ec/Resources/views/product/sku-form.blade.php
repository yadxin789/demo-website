@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head">
    <h1>{{ isset($sku) ? '编辑 SKU' : '新增 SKU' }}：{{ $product->name }}</h1>
</div>
<div class="card ec-card"><div class="card-body">
    @php
        $specLabel = null;
        if (isset($sku) && $sku->specs) {
            $spec = json_decode($sku->specs, true);
            $specLabel = is_array($spec) ? ($spec['label'] ?? null) : null;
        }
    @endphp
    <form method="POST"
          action="{{ isset($sku) ? route('ec.product.sku.update', [$product->id, $sku->id]) : route('ec.product.sku.store', $product->id) }}">
        @csrf @if(isset($sku)) @method('PATCH') @endif
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">SKU 编码</label>
                <input class="form-control" name="sku_code" value="{{ old('sku_code', $sku->sku_code ?? '') }}" required>
            </div>
            <div class="col-md-6">
                <label class="form-label">条形码</label>
                <input class="form-control" name="barcode" value="{{ old('barcode', $sku->barcode ?? '') }}">
            </div>
            <div class="col-md-12">
                <label class="form-label">规格（颜色 / 尺寸 / 版本）</label>
                <input class="form-control" name="specs" value="{{ old('specs', $specLabel) }}" placeholder="如：黑色 / 标准款">
            </div>
            <div class="col-md-4">
                <label class="form-label">成本价</label>
                <input class="form-control" name="cost_price" type="number" step="0.01" min="0" value="{{ old('cost_price', $sku->cost_price ?? '') }}">
            </div>
            <div class="col-md-4">
                <label class="form-label">销售价</label>
                <input class="form-control" name="sale_price" type="number" step="0.01" min="0" value="{{ old('sale_price', $sku->sale_price ?? '') }}">
            </div>
            <div class="col-md-4">
                <label class="form-label">初始库存</label>
                <input class="form-control" name="stock_qty" type="number" min="0" value="{{ old('stock_qty', $sku->stock_qty ?? 0) }}">
            </div>
            <div class="col-md-4">
                <label class="form-label">重量(kg)</label>
                <input class="form-control" name="weight" type="number" step="0.01" min="0" value="{{ old('weight', $sku->weight ?? '') }}">
            </div>
            <div class="col-md-4">
                <label class="form-label">状态</label>
                <select class="form-select" name="status">
                    @foreach (['active' => '启用', 'disabled' => '停用'] as $value => $label)
                        <option value="{{ $value }}" @selected(($sku->status ?? 'active') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="mt-4">
            <button class="btn btn-primary" type="submit">保存 SKU</button>
            <a href="{{ route('ec.product.show', $product->id) }}" class="btn btn-outline-secondary">返回</a>
        </div>
    </form>
</div></div>
@endsection
