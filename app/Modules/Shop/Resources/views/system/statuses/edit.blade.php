@extends('shop::layouts.app')

@section('title', '编辑状态')
@section('heading', '编辑状态')

@section('content')
    <div class="d-flex align-items-center mb-3">
        <a href="{{ route('shop.admin.statuses.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="fa-solid fa-arrow-left me-1"></i>返回列表
        </a>
    </div>

    <div class="card" style="max-inline-size:32rem;">
        <form method="post" action="{{ route('shop.admin.statuses.update', $status) }}" aria-label="编辑状态表单">
            @include('shop::system.statuses._form', ['method' => 'PATCH'])
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check me-1"></i>保存修改</button>
                <a href="{{ route('shop.admin.statuses.index') }}" class="btn btn-outline-secondary">取消</a>
            </div>
        </form>
    </div>
@endsection
