@extends('mes::layouts.app')

@section('title', '站内聊天')
@section('sub', '全员频道与成员私聊')

@section('content')
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="mes-card mb-2">
                <div class="fw-semibold mb-2">频道</div>
                @foreach ($rooms as $room)
                    <a class="d-flex justify-content-between align-items-center py-2 border-bottom text-decoration-none text-dark"
                       href="{{ route('mes.office.chat.show', ['room' => $room->id]) }}">
                        <span><i class="fa-solid fa-comments me-2 text-muted"></i>{{ $room->name }}</span>
                        <i class="fa-solid fa-chevron-right text-muted"></i>
                    </a>
                @endforeach
                @if ($rooms->isEmpty())
                    <div class="text-muted small">还没有频道。</div>
                @endif
            </div>
        </div>

        <div class="col-lg-5">
            <div class="mes-card">
                <div class="fw-semibold mb-2">发起私聊</div>
                <div class="small text-muted mb-2">选择一位成员，建立一对一会话。</div>
                @foreach ($members as $m)
                    <a class="d-flex justify-content-between align-items-center py-2 border-bottom text-decoration-none text-dark"
                       href="{{ route('mes.office.chat.show', ['with' => $m->id]) }}">
                        <span><i class="fa-regular fa-user me-2 text-muted"></i>{{ $m->name }}</span>
                        <span class="badge text-bg-light">私聊</span>
                    </a>
                @endforeach
            </div>
        </div>
    </div>
@endsection
