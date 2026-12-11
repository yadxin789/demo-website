@extends('ec::layouts.app')
@section('title', '消息通知')
@section('content')
<div class="ec-page-head">
    <div>
        <h1>消息通知</h1>
        <div class="text-muted small">共 {{ $rows->total() }} 条，未读 {{ $unread }} 条</div>
    </div>
    @if ($unread > 0)
        <form method="POST" action="{{ route('ec.notifications.read-all') }}">
            @csrf
            <button class="btn btn-outline-secondary btn-sm" type="submit">全部标为已读</button>
        </form>
    @endif
</div>

<div class="card ec-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>标题</th>
                <th>内容</th>
                <th style="width:90px;">状态</th>
                <th style="width:160px;">时间</th>
                <th class="text-end" style="width:110px;">操作</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($rows as $row)
                <tr class="{{ $row->read_at ? '' : 'ec-row-unread' }}">
                    <td class="fw-semibold">{{ $row->title }}</td>
                    <td class="text-muted">{{ $row->body ?: '—' }}</td>
                    <td>
                        @if ($row->read_at)
                            <span class="badge text-bg-secondary">已读</span>
                        @else
                            <span class="badge text-bg-danger">未读</span>
                        @endif
                    </td>
                    <td class="small text-muted">{{ $row->created_at }}</td>
                    <td class="text-end">
                        @if (! $row->read_at)
                            <form method="POST" action="{{ route('ec.notifications.read', $row->id) }}">
                                @csrf
                                <button class="btn btn-sm btn-outline-secondary" type="submit">标为已读</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-5">暂无消息</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($rows->hasPages())
        <div class="card-footer bg-white border-top-0">{{ $rows->links() }}</div>
    @endif
</div>
@endsection
