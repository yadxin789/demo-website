@extends('hr::layouts.app')

@section('title', '企业微信')
@section('sub', '账号绑定 · 通知同步')

@section('content')
    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div class="h6 mb-0">我的企业微信绑定</div>
                        @if ($binding)
                            <span class="badge text-bg-success">已绑定</span>
                        @else
                            <span class="badge text-bg-secondary">未绑定</span>
                        @endif
                    </div>

                    @if ($binding)
                        <div class="alert alert-success small mb-3">
                            已绑定企业微信 UserID：<b>{{ $binding->wecom_userid }}</b>
                            （{{ $binding->bound_at?->format('Y-m-d H:i') }}）。请假审批、合同到期、考勤异常等通知会同时推送。
                        </div>
                        <form method="post" action="{{ route('hr.wecom.unbind') }}">
                            @csrf
                            <button class="btn btn-sm btn-outline-danger" type="submit">解除绑定</button>
                        </form>
                    @else
                        @if (! $configured)
                            <div class="alert alert-warning small">
                                管理员还没有完成企业微信接入，暂时无法扫码绑定。可以先用 UserID 手动绑定，接入生效后自动启用推送。
                            </div>
                        @endif

                        @if ($authorizeUrl)
                            <div class="mb-3">
                                <div class="small text-muted mb-1">方式一：在企业微信里点链接授权（演示环境）</div>
                                <a class="btn btn-sm btn-success" href="{{ $authorizeUrl }}" target="_blank" rel="noopener">
                                    <i class="fa-solid fa-qrcode me-1"></i> 去企业微信授权
                                </a>
                            </div>
                        @endif

                        <form method="post" action="{{ route('hr.wecom.bind') }}">
                            @csrf
                            <div class="small text-muted mb-1">方式二：填写企业微信 UserID（企业微信 → 我 → 个人信息里可见）</div>
                            <div class="input-group input-group-sm" style="max-width:420px">
                                <input class="form-control" name="wecom_userid" value="{{ old('wecom_userid') }}" placeholder="例如 zhangsan" required>
                                <button class="btn btn-primary" type="submit">绑定</button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="h6 mb-3">当前接入状态</div>
                    <div class="alert {{ $configured ? 'alert-success' : 'alert-secondary' }} small">
                        {{ $configured ? '企业微信已接入并启用，通知可同步推送。' : '尚未接入企业微信，仅站内通知可用。' }}
                    </div>
                    <div class="small text-muted mb-2">开通只需三步：</div>
                    <ol class="small text-muted ps-3">
                        <li class="mb-1">企业微信管理后台 → 应用管理 → 自建应用，拿到 AgentId 与 Secret。</li>
                        <li class="mb-1">把应用可见范围设为 HR 相关部门，并配置可信域名。</li>
                        <li>管理员在「企业微信设置」填入 CorpID / AgentId / Secret，启用后成员即可绑定。</li>
                    </ol>
                    @if (auth('hr')->user()?->hasRole('admin'))
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('hr.wecom.settings') }}">企业微信设置</a>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
