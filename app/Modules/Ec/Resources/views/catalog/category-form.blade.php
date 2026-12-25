@extends('ec::layouts.app')
@section('content')
@php $category = $category ?? null; @endphp
<div class="ec-page-head">
    <h1>{{ $category ? '编辑分类' : '新建分类' }}</h1>
</div>
<div class="card ec-card"><div class="card-body">
    <form method="POST" action="{{ $category ? route('ec.category.update', $category->id) : route('ec.category.store') }}">
        @csrf @if ($category) @method('PATCH') @endif
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">分类名称</label>
                <input class="form-control" name="name" value="{{ old('name', $category->name ?? '') }}" required>
            </div>
            <div class="col-md-6">
                <label class="form-label">上级分类</label>
                <select class="form-select" name="parent_id">
                    <option value="">— 顶级分类 —</option>
                    @foreach ($parents as $parent)
                        <option value="{{ $parent->id }}" @selected((int) old('parent_id', $category->parent_id ?? null) === $parent->id)>{{ $parent->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">排序</label>
                <input type="number" class="form-control" name="sort" min="0" value="{{ old('sort', $category->sort ?? 0) }}">
            </div>
            <div class="col-md-6">
                <label class="form-label">状态</label>
                <select class="form-select" name="status">
                    @foreach (['active' => '启用', 'disabled' => '停用'] as $value => $label)
                        <option value="{{ $value }}" @selected(($category->status ?? 'active') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="mt-4">
            <button class="btn btn-primary" type="submit">保存分类</button>
            <a href="{{ route('ec.category.index') }}" class="btn btn-outline-secondary">返回</a>
        </div>
    </form>
</div></div>
@endsection
