@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head"><h1>个人资料</h1></div>
<div class="card ec-card" style="max-width:640px"><div class="card-body">
<form method="POST" action="{{ route('ec.profile.update') }}">
    @csrf @method('PATCH')
    <div class="mb-3"><label class="form-label">姓名</label><input class="form-control" name="name" value="{{ auth('ec')->user()->name }}" required></div>
    <div class="mb-3"><label class="form-label">新密码（留空不修改）</label><input type="password" class="form-control" name="password"></div>
    <div class="mb-3"><label class="form-label">确认新密码</label><input type="password" class="form-control" name="password_confirmation"></div>
    <button class="btn btn-primary" type="submit">保存资料</button>
</form>
</div></div>
@endsection
