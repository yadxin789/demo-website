@extends('shop::layouts.app')
@use(App\Modules\Shop\Models\ChatRoom)

@section('title', $room->type === ChatRoom::TYPE_GROUP ? $room->name : '私聊')
@section('heading', $room->type === ChatRoom::TYPE_GROUP ? $room->name : '私聊')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <a href="{{ route('shop.chat.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="fa-solid fa-arrow-left me-1"></i>返回会话列表
        </a>
        <span class="small text-muted">
            @if ($room->type === ChatRoom::TYPE_GROUP)
                群聊 · {{ $room->users->count() }} 名成员
            @else
                私聊会话
            @endif
        </span>
    </div>

    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif

    <div class="card mb-3">
        <div class="card-body d-flex flex-column gap-3" style="max-block-size:24rem;overflow-y:auto;">
            @forelse ($messages as $message)
                @php($mine = (int) $message->sender_id === (int) auth()->id())
                <div class="d-flex {{ $mine ? 'justify-content-end' : 'justify-content-start' }}">
                    <div class="chat-bubble {{ $mine ? 'chat-bubble-mine' : 'chat-bubble-other' }}">
                        <div class="small text-muted mb-1">{{ $message->sender?->name ?? '系统' }}</div>
                        <div>{{ $message->body }}</div>
                        <div class="small text-muted mt-1 text-end">{{ optional($message->created_at)->format('m-d H:i') }}</div>
                    </div>
                </div>
            @empty
                <div class="text-center text-muted py-5">暂无消息，发送第一条消息吧</div>
            @endforelse
        </div>
    </div>

    <form method="post" action="{{ route('shop.chat.messages.store', $room) }}">
        @csrf
        <div class="d-flex gap-2">
            <textarea name="body" rows="2" class="form-control @error('body') is-invalid @enderror"
                      maxlength="2000" placeholder="输入消息内容…" required>{{ old('body') }}</textarea>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-paper-plane me-1"></i>发送</button>
        </div>
        @error('body')<div class="invalid-feedback d-block" role="alert">{{ $errors->first('body') }}</div>@enderror
    </form>
@endsection
