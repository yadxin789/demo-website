@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head"><h1>{{ $customer ? '编辑客户' : '新建客户' }}</h1></div>
<div class="card ec-card"><div class="card-body">
    <form method="POST" action="{{ $customer ? route('ec.customer.update', $customer->id) : route('ec.customer.store') }}">
        @csrf
        @if ($customer) @method('PATCH') @endif
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">客户昵称</label>
                <input class="form-control" name="nickname" value="{{ old('nickname', $customer->nickname ?? '') }}" required maxlength="120">
            </div>
            <div class="col-md-6">
                <label class="form-label">平台客户号</label>
                <input class="form-control" name="platform_customer_no" value="{{ old('platform_customer_no', $customer->platform_customer_no ?? '') }}" maxlength="120">
            </div>
            <div class="col-md-6">
                <label class="form-label">客户分组</label>
                <select class="form-select" name="group_id">
                    <option value="">未分组</option>
                    @foreach ($groups as $group)
                        <option value="{{ $group->id }}" @selected(old('group_id', $customer->group_id ?? null) == $group->id)>{{ $group->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="mt-4">
            <button class="btn btn-primary" type="submit">保存客户</button>
            <a href="{{ route('ec.customer.index') }}" class="btn btn-outline-secondary">返回</a>
        </div>
    </form>
</div></div>
@endsection
