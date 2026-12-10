<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>登录 - {{ config('products.products.ec.label') }}</title>
    <link rel="icon" href="{{ asset(config('ec.assets.favicon')) }}">
    <link rel="stylesheet" href="{{ asset('assets/ec/vendor/bootstrap/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/ec/vendor/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset(config('ec.assets.css')) }}">
</head>
<body class="ec-login-body">
<div class="ec-login-card">
    <div class="ec-login-brand"><i class="fa-solid fa-store"></i></div>
    <h1>{{ config('products.products.ec.label') }}</h1>
    <p class="text-muted">多平台店铺、商品、订单、库存、售后与结算统一演示后台</p>

    @if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('ec.login.post') }}">
        @csrf
        <div class="mb-3">
            <label class="form-label">账号 / 邮箱</label>
            <input class="form-control" name="account" value="{{ old('account') }}" required autofocus>
        </div>
        <div class="mb-3">
            <label class="form-label">密码</label>
            <input type="password" class="form-control" name="password" required>
        </div>
        <button class="btn btn-primary w-100" type="submit">登录演示后台</button>
    </form>
    <div class="mt-3 text-muted small">演示账号：admin@ec.demo / 123456；其他岗位账号见规划书。</div>
</div>
</body>
</html>
