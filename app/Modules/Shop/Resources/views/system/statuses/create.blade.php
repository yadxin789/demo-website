@extends('shop::layouts.app')

@section('title', '新增状态')
@section('heading', '新增状态')

@section('content')
    <div class="d-flex align-items-center mb-3">
        <a href="{{ route('shop.admin.statuses.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="fa-solid fa-arrow-left me-1"></i>返回列表
        </a>
    </div>

    <div class="card" style="max-inline-size:32rem;">
        <form method="post" action="{{ route('shop.admin.statuses.store') }}" aria-label="新增状态表单">
            @include('shop::system.statuses._form')
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check me-1"></i>保存</button>
                <a href="{{ route('shop.admin.statuses.index') }}" class="btn btn-outline-secondary">取消</a>
            </div>
        </form>
    </div>
@endsection
