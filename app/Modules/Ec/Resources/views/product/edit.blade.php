@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head"><h1>编辑商品：{{ $product->name }}</h1></div>
<div class="card ec-card"><div class="card-body">
<form method="POST" action="{{ route('ec.product.update', $product->id) }}">
    @csrf @method('PATCH')
    <div class="mb-3"><label class="form-label">商品名称</label><input class="form-control" name="name" value="{{ old('name', $product->name) }}" required></div>
    <div class="row">
        <div class="col-md-6 mb-3"><label class="form-label">品牌</label>
            <select class="form-select" name="brand_id">
                @foreach ($brands as $brand)<option value="{{ $brand->id }}" @selected($product->brand_id == $brand->id)>{{ $brand->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-6 mb-3"><label class="form-label">分类</label>
            <select class="form-select" name="category_id">
                @foreach ($categories as $category)<option value="{{ $category->id }}" @selected($product->category_id == $category->id)>{{ $category->name }}</option>@endforeach
            </select>
        </div>
    </div>
    <div class="mb-3"><label class="form-label">单位</label><input class="form-control" name="unit" value="{{ old('unit', $product->unit) }}"></div>
    <div class="mb-3"><label class="form-label">描述</label><textarea class="form-control" name="description" rows="3">{{ old('description', $product->description) }}</textarea></div>
    <div class="mb-3"><label class="form-label">状态</label>
        <select class="form-select" name="status">
            @foreach (['draft' => '草稿', 'listed' => '已上架', 'offline' => '已下架'] as $value => $label)
                <option value="{{ $value }}" @selected($product->status === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <button class="btn btn-primary" type="submit">保存商品主数据</button>
</form>
</div></div>
@endsection
