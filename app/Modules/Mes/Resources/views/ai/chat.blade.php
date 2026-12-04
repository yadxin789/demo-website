@extends('mes::layouts.app')

@section('title', 'AI 助手')
@section('sub', '只读本系统数据 · 不跨产品')

@section('content')
    <div class="row g-3">
        <div class="col-lg-3">
            <div class="mes-card">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div class="fw-semibold">会话</div>
                    <form method="post" action="{{ route('mes.ai.conversations.store') }}">
                        @csrf
                        <button class="btn btn-sm btn-primary" type="submit">新建</button>
                    </form>
                </div>
                @forelse ($conversations as $c)
                    <a class="d-block py-2 border-bottom text-decoration-none {{ $selected && $selected->id === $c->id ? 'text-primary fw-semibold' : 'text-dark' }}"
                       href="{{ route('mes.ai.chat', ['c' => $c->id]) }}">
                        <div class="text-truncate">{{ $c->title }}</div>
                        <div class="text-muted small">{{ $c->updated_at?->format('m-d H:i') }}</div>
                    </a>
                @empty
                    <div class="text-muted small py-2">还没有会话。</div>
                @endforelse
            </div>
        </div>

        <div class="col-lg-9">
            <div class="mes-card">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <div class="fw-semibold">{{ $selected->title ?? '新的会话' }}</div>
                        <div class="text-muted small">模型：{{ $provider?->model ?? '未配置' }}</div>
                    </div>
                    <div class="d-flex gap-2">
                        @if (auth('mes')->user()?->can('ai.view'))
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('mes.ai.assist.index') }}">AI 辅助中心</a>
                        @endif
                        @if ($selected)
                            <form method="post" action="{{ route('mes.ai.conversations.clear', ['conversation' => $selected->id]) }}">
                                @csrf
                                <button class="btn btn-sm btn-outline-secondary" type="submit">清空</button>
                            </form>
                            <form method="post" action="{{ route('mes.ai.conversations.destroy', ['conversation' => $selected->id]) }}">
                                @csrf @method('delete')
                                <button class="btn btn-sm btn-outline-danger" type="submit">删除</button>
                            </form>
                        @endif
                    </div>
                </div>

                <div id="aiBody" style="max-height:420px;overflow:auto;background:#fbfcfe;padding:12px;border:1px solid #eef0f3;border-radius:8px">
                    @forelse ($messages as $m)
                        <div class="d-flex gap-2 mb-3 {{ $m->role === 'user' ? 'flex-row-reverse' : '' }}">
                            <span class="badge {{ $m->role === 'user' ? 'text-bg-primary' : 'text-bg-info' }} align-self-start">
                                {{ $m->role === 'user' ? '我' : 'AI' }}
                            </span>
                            <div class="px-3 py-2 rounded" style="max-width:78%;background:#fff;border:1px solid #e9edf2;white-space:pre-wrap">{{ $m->content }}</div>
                        </div>
                    @empty
                        <div class="text-muted small text-center py-4">还没有对话，从下方示例开始。</div>
                    @endforelse
                </div>

                <form method="post" action="{{ route('mes.ai.ask') }}" class="mt-3">
                    @csrf
                    <input type="hidden" name="conversation_id" value="{{ $selected->id ?? 0 }}">
                    <div class="d-flex flex-wrap gap-2 mb-2">
                        @foreach (['现在有多少工单在产？', '哪些设备处于维修中？', '今天质检记录有多少条？', '帮我写一段班前会安全提示'] as $tip)
                            <span class="badge text-bg-light border ai-tip" data-tip="{{ $tip }}">{{ $tip }}</span>
                        @endforeach
                    </div>
                    <textarea class="form-control mb-2" name="question" id="aiInput" rows="2" maxlength="2000" placeholder="问生产相关问题，例如「在产工单有多少」"></textarea>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted small">AI 只读本系统数据，不会下达工单或改状态。</span>
                        <button class="btn btn-primary" type="submit">发送</button>
                    </div>
                </form>
            </div>
        </div>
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
