@extends('ec::layouts.app')

@section('title', 'AI 智能助手')

@section('content')
<style>
    .ai-chat-page { display:flex; height: calc(100vh - 140px); gap: 16px; }
    .ai-side { width: 260px; flex: 0 0 260px; background:#fff; border:1px solid #e5e7eb; border-radius:10px; display:flex; flex-direction:column; }
    .ai-side-header { padding:12px; border-bottom:1px solid #eef0f2; }
    .ai-side-list { flex:1; overflow-y:auto; padding:8px; }
    .conv-item { padding:10px; border-radius:8px; border:1px solid transparent; margin-bottom:4px; }
    .conv-item.active { background:#eef2ff; border-color:#c7d2fe; }
    .conv-title { font-size:13px; font-weight:600; color:#1f2937; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .conv-meta { font-size:11px; color:#9ca3af; display:flex; justify-content:space-between; gap:6px; }
    .ai-main { flex:1; display:flex; flex-direction:column; background:#fff; border:1px solid #e5e7eb; border-radius:10px; overflow:hidden; }
    .ai-main-head { padding:10px 14px; border-bottom:1px solid #eef0f2; display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
    .ai-main-body { flex:1; overflow-y:auto; padding:16px; background:#f8f9fa; }
    .ai-msg { display:flex; margin-bottom:14px; gap:8px; }
    .ai-msg.user { justify-content:flex-end; }
    .ai-avatar { width:30px; height:30px; border-radius:50%; display:flex; align-items:center; justify-content:center; color:#fff; font-size:13px; flex:0 0 30px; }
    .ai-avatar.assistant { background:linear-gradient(135deg,#667eea,#764ba2); }
    .ai-avatar.user { background:#667eea; }
    .ai-bubble { max-width:76%; border-radius:10px; padding:10px 12px; font-size:14px; line-height:1.7; word-break:break-word; }
    .ai-bubble.user { background:#667eea; color:#fff; white-space:pre-wrap; }
    .ai-bubble.assistant { background:#fff; border:1px solid #e5e7eb; }
    .ai-composer { border-top:1px solid #eef0f2; padding:10px 12px; background:#fff; }
    .ai-composer textarea { resize:none; }
    .ai-chips { display:flex; flex-wrap:wrap; gap:6px; margin-bottom:8px; }
    .chip { display:inline-flex; align-items:center; gap:6px; background:#f3f4f6; border:1px solid #e5e7eb; border-radius:14px; padding:3px 10px; font-size:12px; color:#374151; }
    .chip:hover { background:#eef2ff; border-color:#c7d2fe; }
    .ai-empty { text-align:center; color:#9ca3af; padding:60px 10px; }
</style>

<div class="container-fluid">
    <div class="ai-chat-page">
        <div class="ai-side">
            <div class="ai-side-header">
                <form action="{{ route('ec.ai.clear') }}" method="POST">
                    @csrf
                    <button class="btn btn-primary btn-sm w-100"><i class="fa fa-plus me-1"></i>新建会话</button>
                </form>
            </div>
            <div class="ai-side-list" id="conv-list">
                <div class="conv-item active">
                    <div class="conv-title">当前会话</div>
                    <div class="conv-meta">
                        <span>{{ count($thread) }} 条</span>
                        <span>{{ count($thread) ? '进行中' : '新会话' }}</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="ai-main">
            <div class="ai-main-head">
                <div class="flex-fill" style="min-width:180px;">
                    <div class="fw-bold">AI 智能助手</div>
                    <div class="small text-muted">当前模型：EC 本地演示规则引擎 · 岗位：{{ $roleLabel }}</div>
                </div>
                <span class="badge bg-light text-muted">本地演示</span>
            </div>

            <div class="ai-main-body" id="aiBody">
                <div class="ai-msg">
                    <span class="ai-avatar assistant"><i class="fa fa-robot"></i></span>
                    <div class="ai-bubble assistant">
                        你好，我是 EC 本地 AI 助手。只会基于「{{ $roleLabel }}」岗位可见的数据回答，跨岗位问题会被拒绝。
                    </div>
                </div>

                @foreach ($thread as $message)
                    <div class="ai-msg {{ $message['role'] === 'user' ? 'user' : '' }}">
                        @if ($message['role'] === 'user')
                            <div class="ai-bubble user">{{ $message['text'] }}</div>
                            <span class="ai-avatar user">{{ mb_substr(auth('ec')->user()->name, 0, 1) }}</span>
                        @else
                            <span class="ai-avatar assistant"><i class="fa fa-robot"></i></span>
                            <div class="ai-bubble assistant">{!! nl2br(e($message['text'])) !!}</div>
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="ai-composer">
                <div class="ai-chips">
                    @foreach ($suggestions as $suggestion)
                        <form method="POST" action="{{ route('ec.ai.ask') }}">
                            @csrf
                            <input type="hidden" name="question" value="{{ $suggestion }}">
                            <button type="submit" class="chip">{{ $suggestion }}</button>
                        </form>
                    @endforeach
                </div>
                <form method="POST" action="{{ route('ec.ai.ask') }}">
                    @csrf
                    <div class="input-group">
                        <textarea class="form-control" name="question" rows="2" maxlength="500" required
                                  placeholder="问问订单、库存、售后、结算……"></textarea>
                        <button class="btn btn-primary" type="submit"><i class="fa fa-paper-plane me-1"></i>发送</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        var body = document.getElementById('aiBody');
        if (body) body.scrollTop = body.scrollHeight;
    })();
</script>
@endpush
