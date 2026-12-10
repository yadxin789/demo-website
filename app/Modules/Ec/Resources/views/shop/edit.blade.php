@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head"><h1>编辑店铺：{{ $shop->name }}</h1></div>
<div class="card ec-card"><div class="card-body">
<form method="POST" action="{{ route('ec.shop.update', $shop->id) }}">
    @csrf @method('PATCH')
    <div class="mb-3"><label class="form-label">店铺名称</label><input class="form-control" name="name" value="{{ old('name', $shop->name) }}" required></div>
    <div class="mb-3"><label class="form-label">联系人</label><input class="form-control" name="contact" value="{{ old('contact', $shop->contact) }}"></div>
    <div class="mb-3"><label class="form-label">联系电话</label><input class="form-control" name="phone" value="{{ old('phone', $shop->phone) }}"></div>
    <div class="mb-3"><label class="form-label">地址</label><input class="form-control" name="address" value="{{ old('address', $shop->address) }}"></div>
    <div class="mb-3"><label class="form-label">状态</label>
        <select class="form-select" name="status">
            @foreach (['active' => '启用', 'disabled' => '停用'] as $value => $label)
                <option value="{{ $value }}" @selected($shop->status === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <button class="btn btn-primary" type="submit">保存店铺档案</button>
</form>
</div></div>
@endsection
