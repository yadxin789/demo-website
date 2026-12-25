@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head"><h1>编辑店铺：{{ $shop->name }}</h1></div>
<div class="card ec-card"><div class="card-body">
    <form method="POST" action="{{ route('ec.shop.update', $shop->id) }}">
        @csrf @method('PATCH')
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">店铺编码</label>
                <input class="form-control" value="{{ $shop->code }}" disabled>
            </div>
            <div class="col-md-6">
                <label class="form-label">所属平台</label>
                <select class="form-select" name="platform_id" required>
                    @foreach ($platforms as $platform)
                        <option value="{{ $platform->id }}" @selected($shop->platform_id == $platform->id)>{{ $platform->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">店铺名称</label>
                <input class="form-control" name="name" value="{{ old('name', $shop->name) }}" required>
            </div>
            <div class="col-md-6">
                <label class="form-label">店铺类型</label>
                <input class="form-control" name="shop_type" value="{{ old('shop_type', $shop->shop_type) }}">
            </div>
            <div class="col-md-6">
                <label class="form-label">负责人</label>
                <input class="form-control" name="owner" value="{{ old('owner', $shop->owner) }}">
            </div>
            <div class="col-md-6">
                <label class="form-label">授权状态</label>
                <select class="form-select" name="auth_status" required>
                    @foreach (['authorized' => '已授权', 'expiring' => '即将过期', 'revoked' => '已撤销'] as $value => $label)
                        <option value="{{ $value }}" @selected($shop->auth_status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">经营状态</label>
                <select class="form-select" name="status">
                    @foreach (['active' => '启用', 'disabled' => '停用', 'closed' => '已关闭'] as $value => $label)
                        <option value="{{ $value }}" @selected($shop->status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">联系人</label>
                <input class="form-control" name="contact" value="{{ old('contact', $shop->contact) }}">
            </div>
            <div class="col-md-6">
                <label class="form-label">联系电话</label>
                <input class="form-control" name="phone" value="{{ old('phone', $shop->phone) }}">
            </div>
            <div class="col-md-12">
                <label class="form-label">地址</label>
                <input class="form-control" name="address" value="{{ old('address', $shop->address) }}">
            </div>
        </div>
        <div class="mt-4">
            <button class="btn btn-primary" type="submit">保存店铺档案</button>
            <a href="{{ route('ec.shop.show', $shop->id) }}" class="btn btn-outline-secondary">返回</a>
        </div>
    </form>
</div></div>
@endsection
