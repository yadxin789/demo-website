@extends('mes::layouts.app')

@section('title', $isPrivate ? '私聊 · ' . $peerName : $room->name)
@section('sub', '站内聊天')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.shared.chat') }}">
            <i class="fa-solid fa-arrow-left me-1"></i> 返回频道列表
        </a>
        <div class="d-flex gap-2">
            <form method="post" action="{{ route('mes.office.chat.clear') }}">
                @csrf
                <input type="hidden" name="room_id" value="{{ $room->id }}">
                <button class="btn btn-sm btn-outline-secondary" type="submit">清空我的记录</button>
            </form>
        </div>
    </div>

    <div class="mes-card">
        <div class="fw-semibold mb-3">{{ $room->name }}</div>

        <div id="chatBody" style="max-height:460px;overflow:auto">
            @forelse ($messages as $msg)
                @php($mine = (int) $msg->user_id === (int) auth('mes')->id())
                <div class="d-flex gap-2 mb-3 {{ $mine ? 'flex-row-reverse' : '' }}">
                    <span class="badge text-bg-light align-self-start">{{ $msg->user_name ?: ('成员#' . $msg->user_id) }}</span>
                    <div class="px-3 py-2 rounded" style="max-width:70%;background:{{ $mine ? '#eef4ff' : '#f8fafc' }};border:1px solid #e9edf2;white-space:pre-wrap">{{ $msg->body }}</div>
                    <span class="text-muted small align-self-end">{{ $msg->created_at?->format('m-d H:i') }}</span>
                </div>
            @empty
                <div class="text-muted small py-4 text-center">还没有消息，发第一条吧。</div>
            @endforelse
        </div>

        <form method="post" action="{{ route('mes.office.chat.send') }}" class="mt-3">
            @csrf
            <input type="hidden" name="room_id" value="{{ $room->id }}">
            <div class="input-group">
                <input class="form-control" name="body" maxlength="1000" placeholder="输入消息，回车发送" required>
                <button class="btn btn-primary" type="submit">发送</button>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
<script>
    (function () {
        var body = document.getElementById('chatBody');
        if (body) body.scrollTop = body.scrollHeight;
    })();
</script>
@endpush
