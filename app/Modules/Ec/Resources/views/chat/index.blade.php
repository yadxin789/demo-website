@extends('ec::layouts.app')

@section('title', '全员聊天室')

@section('content')
<div class="container-fluid py-3">
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header fw-bold">频道</div>
                <div class="list-group list-group-flush">
                    @foreach ($rooms as $room)
                        <a class="list-group-item d-flex justify-content-between align-items-center"
                           href="{{ route('ec.chat.show', ['room' => $room['code']]) }}">
                            <span><i class="fa fa-comments text-muted me-2"></i>{{ $room['name'] }}</span>
                            <span class="badge bg-light text-dark">{{ $room['scope'] }}</span>
                        </a>
                    @endforeach
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-header fw-bold">我的频道</div>
                <div class="list-group list-group-flush">
                    @foreach ($rooms as $room)
                        <a class="list-group-item d-flex justify-content-between align-items-center"
                           href="{{ route('ec.chat.show', ['room' => $room['code']]) }}">
                            <span><i class="fa fa-user text-muted me-2"></i>{{ $room['name'] }}</span>
                            <i class="fa fa-chevron-right text-muted"></i>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card">
                <div class="card-header fw-bold">协作成员</div>
                <div class="list-group list-group-flush" style="max-height:480px;overflow:auto">
                    @foreach ($members as $member)
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <span><i class="fa fa-user-o text-muted me-2"></i>{{ $member->name }}</span>
                            @if ((int) $member->id === (int) auth('ec')->id())
                                <span class="badge bg-light text-dark">我</span>
                            @else
                                <span class="badge bg-light text-dark">同事</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
