@extends('hr::layouts.app')

@section('title', '聊天室')
@section('sub', '群聊 · 私聊 · 仅本产品成员可见')

@push('styles')
<style>
    .chat-wrap { display: grid; grid-template-columns: 260px 1fr; gap: 16px; }
    .chat-side, .chat-main { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; }
    .chat-side { overflow: hidden; }
    .chat-side .hd { padding: 12px 14px; border-bottom: 1px solid #eef0f3; font-weight: 600; }
    .chat-side .members { max-height: 520px; overflow: auto; }
    .chat-side a.member { display: flex; align-items: center; gap: 8px; padding: 8px 14px; color: #374151; text-decoration: none; border-bottom: 1px dashed #f1f3f5; }
    .chat-side a.member:hover { background: #f8fafc; }
    .chat-side a.member.on { background: #eef4ff; }
    .avatar { width: 30px; height: 30px; border-radius: 50%; background: #2563eb; color: #fff; display: grid; place-items: center; font-size: 13px; flex: none; }
    .chat-main { display: flex; flex-direction: column; min-height: 560px; }
    .chat-main .hd { padding: 12px 16px; border-bottom: 1px solid #eef0f3; display: flex; justify-content: space-between; align-items: center; }
    .chat-msgs { flex: 1; padding: 14px 16px; overflow: auto; max-height: 480px; background: #fbfcfe; }
    .msg { display: flex; gap: 10px; margin-bottom: 14px; }
    .msg .body { background: #fff; border: 1px solid #e9edf2; border-radius: 8px; padding: 8px 12px; max-width: 72%; }
    .msg.mine { flex-direction: row-reverse; }
    .msg.mine .body { background: #eef4ff; border-color: #dbe7ff; }
    .msg .meta { font-size: 12px; color: #8b95a1; margin-bottom: 4px; }
    .chat-compose { border-top: 1px solid #eef0f3; padding: 10px 14px; }
    .chat-compose textarea { resize: vertical; min-height: 64px; }
    .emoji-bar { display: flex; flex-wrap: wrap; gap: 4px; margin-bottom: 8px; }
    .emoji-bar button { border: 0; background: transparent; font-size: 18px; line-height: 1; padding: 2px 4px; }
    .msg img { max-width: 220px; border-radius: 6px; display: block; }
    @media (max-width: 900px) { .chat-wrap { grid-template-columns: 1fr; } }
</style>
@endpush

@section('content')
    <div class="chat-wrap">
        <aside class="chat-side">
            <div class="hd">系统聊天室</div>
            <div class="members">
                <a class="member {{ $room->room_type === 'system_all' ? 'on' : '' }}" href="{{ route('hr.office.chat') }}">
                    <span class="avatar"><i class="fa-solid fa-users"></i></span>
                    <span>
                        <b class="d-block">系统全员聊天室</b>
                        <span class="text-muted small">{{ $members->count() }} 位成员</span>
                    </span>
                </a>

                <div class="hd" style="border-top:1px solid #eef0f3">成员（双击可私聊）</div>
                @foreach ($members as $m)
                    @continue($m->id === (int) auth('hr')->id())
                    <a class="member {{ ($withId ?? 0) === $m->id ? 'on' : '' }}"
                       href="{{ route('hr.office.chat', ['with' => $m->id]) }}">
                        <span class="avatar">{{ mb_substr($m->name, 0, 1) }}</span>
                        <span>
                            <b class="d-block">{{ $m->name }}@if ($m->id === (int) auth('hr')->id()) （我）@endif</b>
                            <span class="text-muted small">{{ $m->employee_no ?: '未设工号' }}</span>
                        </span>
                    </a>
                @endforeach
            </div>
        </aside>

        <section class="chat-main">
            <div class="hd">
                <div>
                    <b>{{ $isPrivate ? '与 ' . ($target?->name ?? '成员') . ' 的私聊' : '系统全员聊天室' }}</b>
                    <div class="text-muted small">
                        {{ $isPrivate ? '仅双方可见' : '所有成员可见' }} · {{ $messages->count() }} 条消息
                    </div>
                </div>
                <div class="d-flex gap-2">
                    <form method="post" action="{{ route('hr.office.chat.clear', ['room' => $room->id]) }}">
                        @csrf
                        <button class="btn btn-sm btn-outline-secondary" type="submit">清空我的留言板</button>
                    </form>
                </div>
            </div>

            <div class="chat-msgs" id="chatMsgs">
                @forelse ($messages as $msg)
                    @php($mine = $msg->sender_id === (int) auth('hr')->id())
                    <div class="msg {{ $mine ? 'mine' : '' }}">
                        <span class="avatar">{{ mb_substr($msg->sender?->name ?? '?', 0, 1) }}</span>
                        <div>
                            <div class="meta">
                                {{ $msg->sender?->name ?? '已注销成员' }} · {{ $msg->created_at?->format('m-d H:i') }}
                            </div>
                            <div class="body">
                                @if ($msg->msg_type === 'image' && $msg->file_path)
                                    <a href="{{ asset('storage/' . $msg->file_path) }}" target="_blank">
                                        <img src="{{ asset('storage/' . $msg->file_path) }}" alt="{{ $msg->file_name }}">
                                    </a>
                                @elseif ($msg->msg_type === 'file' && $msg->file_path)
                                    <a href="{{ asset('storage/' . $msg->file_path) }}" target="_blank">
                                        <i class="fa-solid fa-paperclip"></i> {{ $msg->file_name }}
                                        <span class="text-muted small">({{ number_format(($msg->file_size ?? 0) / 1024, 1) }} KB)</span>
                                    </a>
                                @endif
                                @if ($msg->content)
                                    <div>{{ $msg->content }}</div>
                                @endif
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="text-center text-muted py-5">还没有消息，发第一条吧。</div>
                @endforelse
            </div>

            <form class="chat-compose" method="post" action="{{ route('hr.office.chat.send', ['room' => $room->id]) }}" enctype="multipart/form-data">
                @csrf
                <div class="emoji-bar">
                    @foreach (['😀','😄','😁','😊','🙂','😉','😍','🤔','👍','🙏','🎉','🔥','✅','⚠️','📌','💡'] as $e)
                        <button type="button" class="emoji" data-emoji="{{ $e }}">{{ $e }}</button>
                    @endforeach
                </div>
                <textarea class="form-control mb-2" name="content" id="chatInput" rows="2" maxlength="2000" placeholder="输入消息，Enter 发送 / Shift+Enter 换行"></textarea>
                <div class="d-flex justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <input class="form-control form-control-sm" type="file" name="file" style="max-width:280px">
                        <span class="text-muted small">支持图片与文件，单个 ≤ 10MB</span>
                    </div>
                    <button class="btn btn-primary btn-sm" type="submit">发送</button>
                </div>
            </form>
        </section>
    </div>
@endsection

@push('scripts')
<script>
    (function () {
        var box = document.getElementById('chatMsgs');
        if (box) { box.scrollTop = box.scrollHeight; }

        document.querySelectorAll('.emoji').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var input = document.getElementById('chatInput');
                input.value += btn.dataset.emoji;
                input.focus();
            });
        });

        var input = document.getElementById('chatInput');
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                input.form.submit();
            }
        });
    })();
</script>
@endpush
