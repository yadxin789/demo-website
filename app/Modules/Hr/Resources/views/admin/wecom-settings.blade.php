@extends('hr::layouts.app')

@section('title', '企业微信设置')
@section('sub', '管理员 · 自建应用接入')

@section('content')
    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div class="h6 mb-0">自建应用参数</div>
                        <span class="badge {{ $configured ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $configured ? '已启用' : '未启用' }}</span>
                    </div>

                    <form method="post" action="{{ route('hr.wecom.settings.save') }}">
                        @csrf
                        <div class="mb-2">
                            <label class="form-label small">企业 ID（CorpID）</label>
                            <input class="form-control form-control-sm" name="corp_id" value="{{ old('corp_id', $config->corp_id ?? '') }}" placeholder="wwxxxxxxxxxxxxxxxx" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small">应用 AgentId</label>
                            <input class="form-control form-control-sm" name="agent_id" value="{{ old('agent_id', $config->agent_id ?? '') }}" placeholder="1000001" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small">应用 Secret（留空表示不修改）</label>
                            <input class="form-control form-control-sm" name="secret" placeholder="已保存的 Secret 不回显">
                        </div>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label small">回调 Token</label>
                                <input class="form-control form-control-sm" name="callback_token" value="{{ old('callback_token', $config->callback_token ?? '') }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small">EncodingAESKey</label>
                                <input class="form-control form-control-sm" name="aes_key" value="{{ old('aes_key', $config->aes_key ?? '') }}">
                            </div>
                        </div>
                        <div class="form-check mt-3">
                            <input class="form-check-input" type="checkbox" id="wecomStatus" name="status" value="1" {{ ($config->status ?? false) ? 'checked' : '' }}>
                            <label class="form-check-label small" for="wecomStatus">启用企业微信推送</label>
                        </div>
                        <button class="btn btn-primary mt-3" type="submit">保存</button>
                        <span class="small text-muted ms-2">已绑定成员：{{ $bound }} 人</span>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="h6 mb-3">接入步骤</div>
                    <ol class="small text-muted ps-3 mb-3">
                        <li class="mb-2">登录 <b>企业微信管理后台</b>（work.weixin.qq.com），进入「应用管理 → 应用 → 自建」创建应用「人事管理」。</li>
                        <li class="mb-2">复制 <b>AgentId</b> 与 <b>Secret</b>；CorpID 在「我的企业 → 企业信息」页底部。</li>
                        <li class="mb-2">在应用详情里设置<b>可信域名</b>（本演示站域名），并添加「网页授权及 JS-SDK」。</li>
                        <li class="mb-2">接收消息：URL 填 <code>{{ config('app.url') }}/hr/wecom/callback</code>，Token / AESKey 与上方一致。</li>
                        <li>保存并勾选启用，成员到「企业微信」页绑定 UserID 即可收到审批与提醒。</li>
                    </ol>
                    @if ($authorizeUrl)
                        <div class="small text-break text-muted">成员授权链接：<br>{{ $authorizeUrl }}</div>
                    @endif
                    <div class="alert alert-light border small mt-3 mb-0">
                        演示环境不发起真实企业微信请求；接入真实企业后，站内通知与企微推送走同一份通知记录。
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
