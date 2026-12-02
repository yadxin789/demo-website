@extends('hr::layouts.app')

@section('title', 'AI 助手')
@section('sub', '基于本系统数据回答，不跨产品')

@push('styles')
<style>
    .ai-wrap { display: grid; grid-template-columns: 240px 1fr; gap: 16px; }
    .ai-side, .ai-main { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; }
    .ai-side .hd { padding: 12px 14px; border-bottom: 1px solid #eef0f3; font-weight: 600; display: flex; justify-content: space-between; align-items: center; }
    .ai-item { display: block; padding: 10px 14px; border-bottom: 1px dashed #f1f3f5; color: #374151; text-decoration: none; }
    .ai-item:hover { background: #f8fafc; }
    .ai-item.on { background: #eef4ff; }
    .ai-main { display: flex; flex-direction: column; min-height: 600px; }
    .ai-main .hd { padding: 12px 16px; border-bottom: 1px solid #eef0f3; display: flex; justify-content: space-between; align-items: center; gap: 10px; }
    .ai-body { flex: 1; padding: 16px; overflow: auto; max-height: 480px; background: #fbfcfe; }
    .ai-msg { display: flex; gap: 10px; margin-bottom: 16px; }
    .ai-msg .bubble { padding: 10px 14px; border-radius: 10px; background: #fff; border: 1px solid #e9edf2; max-width: 76%; white-space: pre-wrap; line-height: 1.7; }
    .ai-msg.user { flex-direction: row-reverse; }
    .ai-msg.user .bubble { background: #eef4ff; border-color: #dbe7ff; }
    .ai-compose { border-top: 1px solid #eef0f3; padding: 12px 16px; }
    .ai-tip { cursor: pointer; }
</style>
@endpush

@section('content')
    <div class="ai-wrap">
        <aside class="ai-side">
            <div class="hd">
                <span>会话</span>
                <form method="post" action="{{ route('hr.ai.conversations.store') }}">
                    @csrf
                    <button class="btn btn-sm btn-primary" type="submit">新建</button>
                </form>
            </div>
            @forelse ($conversations as $c)
                <a class="ai-item {{ $selected && $selected->id === $c->id ? 'on' : '' }}"
                   href="{{ route('hr.ai.chat', ['c' => $c->id]) }}">
                    <b class="d-block text-truncate">{{ $c->title }}</b>
                    <span class="text-muted small">{{ $c->updated_at?->format('m-d H:i') }}</span>
                </a>
            @empty
                <div class="text-muted small p-3">还没有会话，点右上「新建」。</div>
            @endforelse
        </aside>

        <section class="ai-main">
            <div class="hd">
                <div>
                    <b>{{ $selected->title ?? '新的会话' }}</b>
                    <div class="text-muted small">
                        当前模型：{{ $provider?->model ?? '未配置' }}
                        @if (auth('hr')->user()?->hasRole('admin'))
                            · <a href="{{ route('hr.ai.settings') }}">AI 开通与设置</a>
                        @endif
                    </div>
                </div>
                @if ($selected)
                    <div class="d-flex gap-2">
                        <form method="post" action="{{ route('hr.ai.conversations.clear', ['conversation' => $selected->id]) }}">
                            @csrf
                            <button class="btn btn-sm btn-outline-secondary" type="submit">清空</button>
                        </form>
                        <form method="post" action="{{ route('hr.ai.conversations.destroy', ['conversation' => $selected->id]) }}">
                            @csrf @method('delete')
                            <button class="btn btn-sm btn-outline-danger" type="submit">删除</button>
                        </form>
                    </div>
                @endif
            </div>

            <div class="ai-body" id="aiBody">
                @forelse ($messages as $m)
                    <div class="ai-msg {{ $m->role === 'user' ? 'user' : '' }}">
                        <span class="avatar" style="width:32px;height:32px;border-radius:50%;display:grid;place-items:center;background:{{ $m->role === 'user' ? '#2563eb' : '#0f766e' }};color:#fff;flex:none">
                            <i class="fa-solid {{ $m->role === 'user' ? 'fa-user' : 'fa-robot' }}"></i>
                        </span>
                        <div>
                            <div class="text-muted small mb-1">{{ $m->role === 'user' ? '我' : 'AI 助手' }} · {{ $m->created_at?->format('m-d H:i') }}</div>
                            <div class="bubble">{{ $m->content }}</div>
                        </div>
                    </div>
                @empty
                    <div class="text-center text-muted py-5">
                        还没有对话。可以从下面的示例开始。
                    </div>
                @endforelse
            </div>

            <form class="ai-compose" method="post" action="{{ route('hr.ai.ask') }}">
                @csrf
                <input type="hidden" name="conversation_id" value="{{ $selected->id ?? 0 }}">
                <div class="d-flex flex-wrap gap-2 mb-2">
                    @foreach ([
                        '现在在册多少人？各部门怎么分布？',
                        '本月考勤异常主要出在哪些部门？',
                        '合同快到期的人有哪些？',
                        '帮我写一份新员工入职通知',
                    ] as $tip)
                        <span class="badge text-bg-light border ai-tip" data-tip="{{ $tip }}">{{ $tip }}</span>
                    @endforeach
                </div>
                <textarea class="form-control mb-2" name="question" id="aiInput" rows="2" maxlength="2000" placeholder="问人力相关的问题，例如「本月考勤异常有多少」"></textarea>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="text-muted small">AI 只读本系统数据，不会修改任何单据。</span>
                    <button class="btn btn-primary" type="submit">发送</button>
                </div>
            </form>
        </section>
    </div>
@endsection

@push('scripts')
<script>
    (function () {
        var body = document.getElementById('aiBody');
        if (body) body.scrollTop = body.scrollHeight;

        document.querySelectorAll('.ai-tip').forEach(function (chip) {
            chip.addEventListener('click', function () {
                document.getElementById('aiInput').value = chip.dataset.tip;
            });
        });
    })();
</script>
@endpush
