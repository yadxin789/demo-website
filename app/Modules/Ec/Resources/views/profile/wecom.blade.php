@extends('ec::layouts.app')

@section('title', '企业微信')

@section('content')
<h1 class="mb-4">企业微信</h1>

<div class="card">
    <div class="card-header">绑定状态</div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <div class="small text-muted">当前账号</div>
                <div class="fw-bold">{{ $user->name }}（{{ $user->username }}）</div>
            </div>
            <div class="col-md-4">
                <div class="small text-muted">绑定状态</div>
                <div><span class="badge bg-secondary">未绑定</span></div>
            </div>
            <div class="col-md-4">
                <div class="small text-muted">运行模式</div>
                <div class="fw-bold">演示环境 · 不接入真实企业微信</div>
            </div>
        </div>
    </div>
    <div class="card-footer small text-muted">
        演示站不连接企业微信开放平台；正式接入时需要配置企业 ID、应用 Secret 与可信回调地址。
    </div>
</div>
@endsection
