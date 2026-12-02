@extends('pm::layouts.app')

@section('title', '全员聊天室')

@section('content')
<div class="container-fluid py-3">
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header fw-bold">频道</div>
                <div class="list-group list-group-flush">
                    <a class="list-group-item d-flex justify-content-between align-items-center"
                       href="{{ route('pm.lobby-chat.show', ['room' => $allRoom->id]) }}">
                        <span><i class="fa fa-comments text-muted me-2"></i>{{ $allRoom->name }}</span>
                        <i class="fa fa-chevron-right text-muted"></i>
                    </a>
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-header fw-bold">我的私聊</div>
                <div class="list-group list-group-flush">
                    @forelse ($privateRooms as $room)
                        <a class="list-group-item d-flex justify-content-between align-items-center"
                           href="{{ route('pm.lobby-chat.show', ['room' => $room->id]) }}">
                            <span><i class="fa fa-user text-muted me-2"></i>{{ $peerNames[$room->id] ?? '私聊' }}</span>
                            <span class="badge bg-light text-dark">私聊</span>
                        </a>
                    @empty
                        <div class="list-group-item text-muted small">还没有私聊，右侧选一位同事开始。</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card">
                <div class="card-header fw-bold">发起私聊</div>
                <div class="list-group list-group-flush" style="max-height:480px;overflow:auto">
                    @foreach ($members as $m)
                        <a class="list-group-item d-flex justify-content-between align-items-center"
                           href="{{ route('pm.lobby-chat.show', ['with' => $m->id]) }}">
                            <span><i class="fa fa-user-o text-muted me-2"></i>{{ $m->name }}</span>
                            <span class="badge bg-light text-dark">私聊</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
