@extends('ec::layouts.app')
@section('content')
@php $brand = $brand ?? null; @endphp
<div class="ec-page-head">
    <h1>{{ $brand ? '编辑品牌' : '新建品牌' }}</h1>
</div>
<div class="card ec-card"><div class="card-body">
    <form method="POST" action="{{ $brand ? route('ec.brand.update', $brand->id) : route('ec.brand.store') }}">
        @csrf @if ($brand) @method('PATCH') @endif
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">品牌编码</label>
                <input class="form-control" name="code" value="{{ old('code', $brand->code ?? '') }}" required>
            </div>
            <div class="col-md-6">
                <label class="form-label">品牌名称</label>
                <input class="form-control" name="name" value="{{ old('name', $brand->name ?? '') }}" required>
            </div>
            <div class="col-md-6">
                <label class="form-label">状态</label>
                <select class="form-select" name="status">
                    @foreach (['active' => '启用', 'disabled' => '停用'] as $value => $label)
                        <option value="{{ $value }}" @selected(($brand->status ?? 'active') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-12">
                <label class="form-label">备注</label>
                <textarea class="form-control" name="remark" rows="2">{{ old('remark', $brand->remark ?? '') }}</textarea>
            </div>
        </div>
        <div class="mt-4">
            <button class="btn btn-primary" type="submit">保存品牌</button>
            <a href="{{ route('ec.brand.index') }}" class="btn btn-outline-secondary">返回</a>
        </div>
    </form>
</div></div>
@endsection
