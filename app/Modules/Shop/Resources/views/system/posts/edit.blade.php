@extends('shop::layouts.app')

@section('title', '编辑岗位')
@section('heading', '编辑岗位')

@section('content')
    <div class="d-flex align-items-center mb-3">
        <a href="{{ route('shop.admin.posts.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="fa-solid fa-arrow-left me-1"></i>返回列表
        </a>
    </div>

    <div class="card" style="max-inline-size:32rem;">
        <form method="post" action="{{ route('shop.admin.posts.update', $post) }}" aria-label="编辑岗位表单">
            @include('shop::system.posts._form', ['method' => 'PATCH'])
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check me-1"></i>保存修改</button>
                <a href="{{ route('shop.admin.posts.index') }}" class="btn btn-outline-secondary">取消</a>
            </div>
        </form>
    </div>
@endsection
