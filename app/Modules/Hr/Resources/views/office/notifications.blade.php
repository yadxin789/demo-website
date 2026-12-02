@extends('hr::layouts.app')

@section('title', '消息通知')
@section('sub', '只发给本产品账号，不跨产品')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <div class="h5 mb-1">我的通知</div>
            <div class="text-muted small">收件箱 {{ $rows->count() }} 条，未读 <b>{{ $unread }}</b> 条</div>
        </div>
        <div class="d-flex gap-2">
            @if ($unread > 0)
                <form method="post" action="{{ route('hr.office.notifications.read-all') }}">
                    @csrf
                    <button class="btn btn-sm btn-primary" type="submit">全部标为已读</button>
                </form>
            @endif
            @if (auth('hr')->user()?->hasRole('admin'))
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('hr.system.notifications') }}">去发通知</a>
            @endif
        </div>
    </div>

    @if ($rows->isEmpty())
        <div class="alert alert-light border text-center py-5 mb-0">
            收件箱是空的。管理员在「系统管理 · 站内通知」发出通知后会出现在这里。
        </div>
    @else
        <div class="list-group">
            @foreach ($rows as $n)
                @php
                    $tone = ['success' => 'success', 'warning' => 'warning', 'info' => 'secondary'][$n->level] ?? 'secondary';
                @endphp
                <div class="list-group-item {{ $n->read_at ? '' : 'bg-light border-start border-4 border-primary' }}">
                    <div class="d-flex justify-content-between align-items-start gap-3">
                        <div class="flex-grow-1">
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="badge text-bg-{{ $tone }}">{{ ['info' => '普通', 'success' => '好消息', 'warning' => '提醒'][$n->level] ?? '普通' }}</span>
                                <b>{{ $n->title }}</b>
                                @if (! $n->read_at)
                                    <span class="badge text-bg-danger">未读</span>
                                @endif
                            </div>
                            <div class="text-muted small">{{ $n->body }}</div>
                            <div class="text-muted small mt-1">
                                来自 {{ $n->from }} · {{ \Illuminate\Support\Carbon::parse($n->created_at)->format('Y-m-d H:i') }}
                            </div>
                        </div>
                        @if (! $n->read_at)
                            <form method="post" action="{{ route('hr.office.notifications.read', ['id' => $n->id]) }}">
                                @csrf
                                <button class="btn btn-sm btn-outline-secondary" type="submit">标记已读</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
@endsection
