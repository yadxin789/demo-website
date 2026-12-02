@extends('pm::layouts.app')

@section('title', $title)

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <a class="btn btn-sm btn-outline-secondary" href="{{ route('pm.lobby-chat.index') }}">
            <i class="fa fa-arrow-left me-1"></i> 返回频道列表
        </a>
        <form method="post" action="{{ route('pm.lobby-chat.clear') }}">
            @csrf
            <input type="hidden" name="room_id" value="{{ $room->id }}">
            <button class="btn btn-sm btn-outline-secondary" type="submit">清空我的记录</button>
        </form>
    </div>

    <div class="card">
        <div class="card-header fw-bold">{{ $title }}</div>
        <div class="card-body" id="chatBody" style="max-height:460px;overflow:auto;background:#fbfcfe">
            @forelse ($messages as $msg)
                @php($mine = (int) $msg->user_id === (int) auth()->id())
                <div class="d-flex gap-2 mb-3 {{ $mine ? 'flex-row-reverse' : '' }}">
                    <span class="badge bg-light text-dark align-self-start">{{ $msg->user_name ?: ('成员#' . $msg->user_id) }}</span>
                    <div class="px-3 py-2 rounded" style="max-width:70%;background:{{ $mine ? '#eef4ff' : '#fff' }};border:1px solid #e9edf2;white-space:pre-wrap">{{ $msg->body }}</div>
                    <span class="text-muted small align-self-end">{{ $msg->created_at?->format('m-d H:i') }}</span>
                </div>
            @empty
                <div class="text-muted small text-center py-4">还没有消息，发第一条吧。</div>
            @endforelse
        </div>
        <div class="card-body border-top">
            <form method="post" action="{{ route('pm.lobby-chat.send') }}">
                @csrf
                <input type="hidden" name="room_id" value="{{ $room->id }}">
                <div class="input-group">
                    <input class="form-control" name="body" maxlength="1000" placeholder="输入消息" required>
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
        var body = document.getElementById('chatBody');
        if (body) body.scrollTop = body.scrollHeight;
    })();
</script>
@endpush
