@extends('mes::layouts.app')

@section('title', '后台 · AI 开通引导')
@section('sub', 'AI 助手、智能排产建议与质量归因的演示配置；本批次保存参数，不发起外部调用')

@section('content')
    <div class="mes-card">
        <div style="font-weight:600; margin-bottom:12px">AI 接入配置</div>
        <div class="alert alert-info small mb-3">
            MES 演示环境中的 AI 质检视觉、预测性维护属于外部依赖模块；当前页面仅保存后台参数与开通说明，不代表已连接模型服务。
        </div>

        <form method="post" action="{{ route('mes.admin.ai-setup.save') }}" class="row g-3">
            @csrf
            @method('PUT')

            <div class="col-md-6">
                <label class="form-label">模型服务商</label>
                <select name="provider" class="form-select">
                    @php($provider = data_get($settings, 'ai.provider', ''))
                    <option value="">未选择</option>
                    @foreach (['openai-compatible' => 'OpenAI 兼容接口', 'deepseek' => 'DeepSeek', 'qwen' => '通义千问', 'other' => '其他'] as $key => $label)
                        <option value="{{ $key }}" @selected($provider === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">模型名称</label>
                <input name="model" class="form-control" value="{{ data_get($settings, 'ai.model', '') }}" placeholder="例如 gpt-4o-mini / deepseek-chat">
            </div>
            <div class="col-md-6">
                <label class="form-label">接口地址</label>
                <input name="base_url" class="form-control" value="{{ data_get($settings, 'ai.base_url', '') }}" placeholder="https://api.example.com/v1">
            </div>
            <div class="col-md-6">
                <label class="form-label">API Key</label>
                <input name="api_key" type="password" class="form-control" value="{{ data_get($settings, 'ai.api_key', '') }}" placeholder="仅演示保存，生产环境应使用密钥托管">
            </div>
            <div class="col-12">
                <label class="form-label">备注 / 开通说明</label>
                <textarea name="note" class="form-control" rows="3" placeholder="记录开通账号、配额、负责人或待对接的 AI 场景">{{ data_get($settings, 'ai.note', '') }}</textarea>
            </div>
            <div class="col-12">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="ai_enabled" value="1" id="ai_enabled" @checked(data_get($settings, 'ai.enabled', false))>
                    <label class="form-check-label" for="ai_enabled">演示环境启用 AI 能力开关</label>
                </div>
            </div>
            <div class="col-12">
                <button class="btn btn-primary">保存 AI 设置</button>
                <a class="btn btn-outline-secondary" href="{{ route('mes.system.users.index') }}">返回后台</a>
            </div>
        </form>
    </div>
@endsection
