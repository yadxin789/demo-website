@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head"><h1>新建商品</h1></div>
<div class="card ec-card"><div class="card-body">
    <form method="POST" action="{{ route('ec.product.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">SPU 编码</label>
                <input class="form-control" name="code" value="{{ old('code') }}" required>
            </div>
            <div class="col-md-6">
                <label class="form-label">商品名称</label>
                <input class="form-control" name="name" value="{{ old('name') }}" required>
            </div>
            <div class="col-md-6">
                <label class="form-label">品牌</label>
                <select class="form-select" name="brand_id">
                    <option value="">—</option>
                    @foreach ($brands as $brand)
                        <option value="{{ $brand->id }}" @selected(old('brand_id') == $brand->id)>{{ $brand->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">分类</label>
                <select class="form-select" name="category_id">
                    <option value="">—</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected(old('category_id') == $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">单位</label>
                <input class="form-control" name="unit" value="{{ old('unit') }}" placeholder="件 / 台">
            </div>
            <div class="col-md-4">
                <label class="form-label">重量(kg)</label>
                <input class="form-control" name="weight" type="number" step="0.01" min="0" value="{{ old('weight') }}">
            </div>
            <div class="col-md-4">
                <label class="form-label">体积(m³)</label>
                <input class="form-control" name="volume" type="number" step="0.001" min="0" value="{{ old('volume') }}">
            </div>
            <div class="col-md-12">
                <label class="form-label">商品描述</label>
                <textarea class="form-control" name="description" rows="3">{{ old('description') }}</textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label">主图</label>
                <input class="form-control" type="file" name="main_image" accept="image/*">
            </div>
            <div class="col-md-6">
                <label class="form-label">状态</label>
                <select class="form-select" name="status">
                    @foreach (['draft' => '草稿', 'listed' => '已上架', 'offline' => '已下架'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', 'draft') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="mt-4">
            <button class="btn btn-primary" type="submit">保存商品</button>
            <a href="{{ route('ec.product.index') }}" class="btn btn-outline-secondary">返回</a>
        </div>
    </form>
</div></div>
@endsection
