@extends('ec::layouts.app')
@section('title', '重置密码')
@section('content')
<div class="ec-page-head"><h1>重置密码</h1></div>
<div class="card ec-card" style="max-width:560px">
    <div class="card-body">
        <form method="POST" action="{{ route('ec.password.update') }}">
            @csrf @method('PATCH')
            <div class="mb-3">
                <label class="form-label">当前密码</label>
                <input type="password" class="form-control @error('current_password') is-invalid @enderror"
                       name="current_password" required autocomplete="current-password">
                @error('current_password')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="mb-3">
                <label class="form-label">新密码</label>
                <input type="password" class="form-control" name="password" required minlength="6" autocomplete="new-password">
                <div class="form-text">至少 6 位，演示账号默认密码为 123456。</div>
            </div>
            <div class="mb-3">
                <label class="form-label">确认新密码</label>
                <input type="password" class="form-control" name="password_confirmation" required minlength="6" autocomplete="new-password">
            </div>
            <button class="btn btn-primary" type="submit">保存新密码</button>
        </form>
    </div>
</div>
@endsection
