@extends('ec::layouts.app')

@section('title', '通知中心')

@section('content')
<h1 class="mb-4">通知中心</h1>

<div class="d-flex align-items-center gap-3 mb-3">
    @if ($unread > 0)
        <form method="POST" action="{{ route('ec.notifications.read-all') }}">
            @csrf
            <button class="btn btn-primary btn-sm" type="submit">全部标为已读</button>
        </form>
    @endif
    <span class="text-muted small">共 {{ $rows->total() }} 条通知，未读 {{ $unread }} 条</span>
</div>

<div class="list-group">
    @forelse ($rows as $row)
        <div class="list-group-item {{ $row->read_at ? '' : 'list-group-item-warning' }}">
            <div class="d-flex justify-content-between align-items-start gap-3">
                <div class="flex-fill">
                    <h5 class="fw-bold mb-1">{{ $row->title }}</h5>
                    <div class="text-muted small">{{ $row->body ?: '—' }}</div>
                </div>
                <div class="text-end flex-shrink-0">
                    <div class="text-muted small mb-2">
                        {{ \Illuminate\Support\Carbon::parse($row->created_at)->diffForHumans() }}
                    </div>
                    <div class="d-flex flex-column gap-1">
                        @if (! $row->read_at)
                            <form method="POST" action="{{ route('ec.notifications.read', $row->id) }}">
                                @csrf
                                <button class="btn btn-sm btn-secondary w-100" type="submit">标为已读</button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('ec.notifications.delete', $row->id) }}"
                              onsubmit="return confirm('确定删除这条通知？')">
                            @csrf
                            <button class="btn btn-sm btn-danger w-100" type="submit">删除</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    @empty
        <div class="list-group-item text-center text-muted py-5">暂无通知</div>
    @endforelse
</div>

<div class="mt-3">{{ $rows->links() }}</div>
@endsection
