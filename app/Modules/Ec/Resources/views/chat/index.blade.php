@extends('ec::layouts.app')
@section('title', '聊天室')
@section('content')
<div class="ec-page-head">
    <div>
        <h1>聊天室</h1>
        <div class="text-muted small">站内协作消息，仅保存在本地演示库</div>
    </div>
</div>

<div class="card ec-card">
    <div class="card-header">
        <div class="d-flex flex-wrap gap-2">
            @foreach ($rooms as $item)
                <a class="btn btn-sm {{ $item['code'] === $room['code'] ? 'btn-primary' : 'btn-outline-secondary' }}"
                   href="{{ route('ec.chat', ['room' => $item['code']]) }}">
                    <i class="fa-solid fa-comments me-1"></i>{{ $item['name'] }}
                    <span class="badge text-bg-light ms-1">{{ $item['scope'] }}</span>
                </a>
            @endforeach
        </div>
    </div>

    <div class="ec-chat-stream">
        @forelse ($messages as $message)
            @php
                $mine = (int) $message->user_id === (int) $me;
            @endphp
            <div class="ec-chat-row {{ $mine ? 'is-mine' : '' }}">
                @if ($message->avatar_path)
                    <img class="ec-avatar ec-avatar-sm ec-avatar-img" src="{{ asset('storage/' . $message->avatar_path) }}" alt="头像">
                @else
                    <span class="ec-avatar ec-avatar-sm">{{ mb_substr($message->user_name ?? '?', 0, 1) }}</span>
                @endif
                <div class="ec-chat-bubble">
                    <div class="ec-chat-meta">
                        <span>{{ $message->user_name ?? '已删除账号' }}</span>
                        <span class="text-muted">{{ \Illuminate\Support\Carbon::parse($message->created_at)->format('m-d H:i') }}</span>
                    </div>
                    <div class="ec-chat-body">{{ $message->body }}</div>
                </div>
            </div>
        @empty
            <div class="text-center text-muted py-5">暂无消息，发一条打个招呼吧</div>
        @endforelse
    </div>

    <div class="card-footer bg-white">
        <form method="POST" action="{{ route('ec.chat.send', $room['code']) }}" class="d-flex gap-2">
            @csrf
            <input type="text" name="body" class="form-control" maxlength="500" required
                   placeholder="发送到「{{ $room['name'] }}」" autocomplete="off">
            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-paper-plane me-1"></i>发送</button>
        </form>
    </div>
</div>
@endsection
