@extends('mes::layouts.app')

@section('title', '个人资料')
@section('sub', '账号信息与密码')

@section('content')
    <div class="d-flex align-items-center mb-3">
        <a href="{{ route('mes.dashboard') }}" class="btn btn-outline-secondary btn-sm">
            <i class="fa-solid fa-arrow-left me-1"></i>返回工作台
        </a>
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="mes-card">
                <h3>基本资料</h3>
                <form method="post" action="{{ route('mes.profile.update') }}">
                    @csrf
                    @method('PATCH')

                    <div class="mb-3">
                        <label class="form-label">姓名</label>
                        <input type="text" name="name" class="form-control" value="{{ old('name', $user->name) }}" required maxlength="120">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">登录账号</label>
                        <input type="text" class="form-control" value="{{ $user->username }}" disabled>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">工号</label>
                        <input type="text" class="form-control" value="{{ $user->employee_no ?? '—' }}" disabled>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">部门 / 岗位</label>
                        <input type="text" class="form-control"
                               value="{{ trim(($user->department?->name ?? '').' / '.($user->position?->name ?? ''), ' / ') ?: '—' }}" disabled>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">角色</label>
                        <input type="text" class="form-control" value="{{ $user->roleLabel() }}" disabled>
                    </div>

                    <button type="submit" class="btn btn-primary">保存资料</button>
                </form>
            </div>
        </div>

        <div class="col-lg-6" id="password">
            <div class="mes-card">
                <h3>修改密码</h3>
                <form method="post" action="{{ route('mes.password.update') }}">
                    @csrf
                    @method('PATCH')

                    <div class="mb-3">
                        <label class="form-label">当前密码</label>
                        <input type="password" name="current_password" class="form-control" required>
                        @error('current_password')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label">新密码</label>
                        <input type="password" name="password" class="form-control" required minlength="6">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">确认新密码</label>
                        <input type="password" name="password_confirmation" class="form-control" required minlength="6">
                        @error('password')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>

                    <button type="submit" class="btn btn-primary">更新密码</button>
                </form>
            </div>
        </div>
    </div>
@endsection
