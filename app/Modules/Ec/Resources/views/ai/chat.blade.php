@extends('ec::layouts.app')
@section('title', 'AI 助手')
@section('content')
<div class="ec-page-head">
    <div>
        <h1>AI 助手</h1>
        <div class="text-muted small">{{ $roleLabel }} · 本地演示知识库，按岗位权限回答</div>
    </div>
    @if (! empty($thread))
        <form method="POST" action="{{ route('ec.ai.clear') }}">
            @csrf
            <button class="btn btn-outline-secondary btn-sm" type="submit">清空会话</button>
        </form>
    @endif
</div>

<div class="card ec-card">
    <div class="card-header">
        <div class="ec-ai-suggest">
            @foreach ($suggestions as $suggestion)
                <form method="POST" action="{{ route('ec.ai.ask') }}">
                    @csrf
                    <input type="hidden" name="question" value="{{ $suggestion }}">
                    <button class="btn btn-sm btn-outline-secondary" type="submit">{{ $suggestion }}</button>
                </form>
            @endforeach
        </div>
    </div>

    <div class="ec-chat-stream ec-ai-stream">
        <div class="ec-chat-row">
            <span class="ec-avatar ec-avatar-sm ec-ai-avatar"><i class="fa-solid fa-robot"></i></span>
            <div class="ec-chat-bubble">
                <div class="ec-chat-meta"><span>AI 助手</span><span class="text-muted">演示</span></div>
                <div class="ec-chat-body">你好，我是 EC 本地 AI 助手。只会基于「{{ $roleLabel }}」岗位可见的数据回答，跨岗位问题会被拒绝。</div>
            </div>
        </div>

        @foreach ($thread as $message)
            <div class="ec-chat-row {{ $message['role'] === 'user' ? 'is-mine' : '' }}">
                @if ($message['role'] === 'user')
                    <span class="ec-avatar ec-avatar-sm">{{ mb_substr(auth('ec')->user()->name, 0, 1) }}</span>
                @else
                    <span class="ec-avatar ec-avatar-sm ec-ai-avatar"><i class="fa-solid fa-robot"></i></span>
                @endif
                <div class="ec-chat-bubble">
                    <div class="ec-chat-meta">
                        <span>{{ $message['role'] === 'user' ? auth('ec')->user()->name : 'AI 助手' }}</span>
                        <span class="text-muted">{{ $message['at'] }}</span>
                    </div>
                    <div class="ec-chat-body">{!! nl2br(e($message['text'])) !!}</div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card-footer bg-white">
        <form method="POST" action="{{ route('ec.ai.ask') }}" class="d-flex gap-2">
            @csrf
            <input type="text" name="question" class="form-control" maxlength="500" required
                   placeholder="问问订单、库存、售后、结算……" autocomplete="off">
            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-paper-plane me-1"></i>发送</button>
        </form>
    </div>
</div>
@endsection
