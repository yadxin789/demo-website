@extends('ec::layouts.app')
@section('content')
@php $warehouse = $warehouse ?? null; @endphp
<div class="ec-page-head">
    <h1>{{ $warehouse ? '编辑仓库' : '新建仓库' }}</h1>
</div>
<div class="card ec-card"><div class="card-body">
    <form method="POST" action="{{ $warehouse ? route('ec.inventory.warehouse.update', $warehouse->id) : route('ec.inventory.warehouse.store') }}">
        @csrf @if ($warehouse) @method('PATCH') @endif
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">仓库编码</label>
                <input class="form-control" name="code" value="{{ old('code', $warehouse->code ?? '') }}" required>
            </div>
            <div class="col-md-6">
                <label class="form-label">仓库名称</label>
                <input class="form-control" name="name" value="{{ old('name', $warehouse->name ?? '') }}" required>
            </div>
            <div class="col-md-6">
                <label class="form-label">负责人</label>
                <input class="form-control" name="manager" value="{{ old('manager', $warehouse->manager ?? '') }}">
            </div>
            <div class="col-md-6">
                <label class="form-label">状态</label>
                <select class="form-select" name="status">
                    @foreach (['active' => '启用', 'disabled' => '停用'] as $value => $label)
                        <option value="{{ $value }}" @selected(($warehouse->status ?? 'active') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-12">
                <label class="form-label">地址</label>
                <textarea class="form-control" name="address" rows="2">{{ old('address', $warehouse->address ?? '') }}</textarea>
            </div>
        </div>
        <div class="mt-4">
            <button class="btn btn-primary" type="submit">保存仓库</button>
            <a href="{{ route('ec.inventory.warehouses') }}" class="btn btn-outline-secondary">返回</a>
        </div>
    </form>
</div></div>
@endsection
