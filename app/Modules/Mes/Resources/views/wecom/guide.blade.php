@extends('mes::layouts.app')

@section('title', '企业微信')
@section('sub', '账号绑定 · 预警推送')

@section('content')
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="mes-card mb-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div class="fw-semibold">我的企业微信绑定</div>
                    <span class="badge {{ $binding ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $binding ? '已绑定' : '未绑定' }}</span>
                </div>

                @if ($binding)
                    <div class="alert alert-success small mb-3">
                        已绑定 UserID：<b>{{ $binding->wecom_userid }}</b>（{{ $binding->bound_at?->format('Y-m-d H:i') }}）。
                        设备点检到期、工单逾期、质检不合格等预警可同步推送。
                    </div>
                    <form method="post" action="{{ route('mes.wecom.unbind') }}">
                        @csrf
                        <button class="btn btn-sm btn-outline-danger" type="submit">解除绑定</button>
                    </form>
                @else
                    @if (! $configured)
                        <div class="alert alert-warning small">管理员尚未完成企业微信接入，可先手动填 UserID 绑定，接入生效后自动启用推送。</div>
                    @endif

                    @if ($authorizeUrl)
                        <div class="mb-3">
                            <div class="small text-muted mb-1">方式一：企业微信内授权（演示环境）</div>
                            <a class="btn btn-sm btn-success" href="{{ $authorizeUrl }}" target="_blank" rel="noopener">去企业微信授权</a>
                        </div>
                    @endif

                    <form method="post" action="{{ route('mes.wecom.bind') }}">
                        @csrf
                        <label class="form-label small">方式二：填写企业微信 UserID</label>
                        <div class="input-group input-group-sm" style="max-width:420px">
                            <input class="form-control" name="wecom_userid" placeholder="例如 zhangsan" required>
                            <button class="btn btn-primary" type="submit">绑定</button>
                        </div>
                    </form>
                @endif
            </div>
        </div>

        <div class="col-lg-5">
            <div class="mes-card h-100">
                <div class="fw-semibold mb-2">当前接入状态</div>
                <div class="alert {{ $configured ? 'alert-success' : 'alert-secondary' }} small">
                    {{ $configured ? '企业微信已接入并启用。' : '尚未接入企业微信，仅站内通知可用。' }}
                </div>
                <div class="small text-muted mb-1">开通三步：</div>
                <ol class="small text-muted ps-3">
                    <li class="mb-1">企业微信后台建自建应用「智能制造 MES」，拿 AgentId / Secret。</li>
                    <li class="mb-1">设置可信域名与可见范围（计划、生产、质检、设备）。</li>
                    <li>管理员填 CorpID / AgentId / Secret 并启用，成员再绑定。</li>
                </ol>
                @if (auth('mes')->user()?->hasRole('admin'))
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('mes.wecom.settings') }}">企业微信设置</a>
                @endif
            </div>
        </div>
    </div>
@endsection
