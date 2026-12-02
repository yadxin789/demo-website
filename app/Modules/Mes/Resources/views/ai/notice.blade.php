@extends('mes::layouts.app')

@section('title', 'AI 助手')
@section('sub', '尚未开通 · 三步启用')

@section('content')
    <div class="mes-card">
        <div class="d-flex align-items-center gap-3 mb-3">
            <span style="width:44px;height:44px;border-radius:12px;background:#eef4ff;color:#2563eb;display:grid;place-items:center">
                <i class="fa-solid fa-robot"></i>
            </span>
            <div>
                <div class="fw-semibold">AI 智能助手还没开通</div>
                <div class="text-muted small">开通后可用自然语言查工单、设备、质检数据，生成班前会要点与异常分析草稿。</div>
            </div>
        </div>

        <div class="alert alert-light border small">
            <b>三步开通：</b>①选服务商（DeepSeek / 通义千问 / 豆包 / 腾讯混元）②申请 API Key ③在「AI 开通引导与设置」填地址、模型、Key 并测试连接。
        </div>

        @if ($isAdmin)
            <a class="btn btn-primary" href="{{ route('mes.admin.ai-setup') }}">去 AI 开通与设置</a>
        @else
            <div class="text-muted small">AI 由系统管理员统一开通，开通后本页会直接进入对话。</div>
        @endif
    </div>
@endsection
