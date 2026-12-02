@extends('mes::layouts.app')

@section('title', '后台 · 企业微信设置')
@section('sub', '自建应用接入 · MES 独立配置')

@section('content')
    <div class="row g-3">
        <div class="col-lg-6">
            <div class="mes-card h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="fw-semibold">自建应用参数</div>
                    <span class="badge {{ $configured ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $configured ? '已启用' : '未启用' }}</span>
                </div>

                <form method="post" action="{{ route('mes.wecom.settings.save') }}">
                    @csrf @method('put')
                    <div class="mb-2">
                        <label class="form-label small">企业 ID（CorpID）</label>
                        <input class="form-control form-control-sm" name="corp_id" value="{{ $config->corp_id ?? '' }}" placeholder="wwxxxxxxxxxxxxxxxx" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">应用 AgentId</label>
                        <input class="form-control form-control-sm" name="agent_id" value="{{ $config->agent_id ?? '' }}" placeholder="1000001" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">应用 Secret（留空不修改）</label>
                        <input class="form-control form-control-sm" name="secret" placeholder="已保存的 Secret 不回显">
                    </div>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label small">回调 Token</label>
                            <input class="form-control form-control-sm" name="callback_token" value="{{ $config->callback_token ?? '' }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">EncodingAESKey</label>
                            <input class="form-control form-control-sm" name="aes_key" value="{{ $config->aes_key ?? '' }}">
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

        <div class="col-lg-6">
            <div class="mes-card">
                <div class="fw-semibold mb-2">接入步骤</div>
                <ol class="small text-muted ps-3 mb-0">
                    <li class="mb-2">企业微信管理后台 → 应用管理 → 自建，创建「智能制造 MES」应用。</li>
                    <li class="mb-2">复制 AgentId、Secret；CorpID 在「我的企业 · 企业信息」页底部。</li>
                    <li class="mb-2">设置可信域名（本演示站域名）并开启网页授权。</li>
                    <li class="mb-2">接收消息 URL 填 <code>{{ config('app.url') }}/mes/wecom/callback</code>，Token/AESKey 与上方一致。</li>
                    <li>保存并勾选启用，成员到「企业微信」页绑定 UserID。</li>
                </ol>
                <div class="alert alert-light border small mt-3 mb-0">演示环境不发起真实企业微信请求；接入真实企业后，预警推送与站内通知共用同一份记录。</div>
            </div>
        </div>
    </div>
@endsection
