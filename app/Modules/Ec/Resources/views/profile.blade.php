@extends('ec::layouts.app')
@section('title', '个人资料')
@section('content')
<div class="ec-page-head"><h1>个人资料</h1></div>
<div class="card ec-card" style="max-width:640px">
    <div class="card-body">
        <div class="d-flex align-items-center gap-3 mb-4">
            @if ($user->avatar_path)
                <img class="ec-avatar ec-avatar-lg ec-avatar-img" src="{{ asset('storage/' . $user->avatar_path) }}" alt="头像">
            @else
                <span class="ec-avatar ec-avatar-lg">{{ mb_substr($user->name, 0, 1) }}</span>
            @endif
            <div>
                <div class="fw-semibold">{{ $user->name }}</div>
                <div class="small text-muted">
                    {{ $user->department?->name ?? '未分配部门' }} · {{ $user->position?->name ?? '未分配岗位' }}
                </div>
            </div>
        </div>

        <form method="POST" action="{{ route('ec.profile.update') }}">
            @csrf @method('PATCH')
            <div class="mb-3">
                <label class="form-label">姓名</label>
                <input class="form-control" name="name" value="{{ old('name', $user->name) }}" required maxlength="120">
            </div>
            <div class="mb-3">
                <label class="form-label">邮箱</label>
                <input class="form-control" type="email" name="email" value="{{ old('email', $user->email) }}" required maxlength="190">
            </div>
            <div class="mb-3">
                <label class="form-label">登录账号</label>
                <input class="form-control" value="{{ $user->username }}" disabled>
                <div class="form-text">登录账号与岗位由系统管理员在后台维护。</div>
            </div>
            <button class="btn btn-primary" type="submit">保存资料</button>
            <a class="btn btn-outline-secondary" href="{{ route('ec.password') }}">重置密码</a>
            <a class="btn btn-outline-secondary" href="{{ route('ec.avatar') }}">更换头像</a>
        </form>
    </div>
</div>
@endsection
