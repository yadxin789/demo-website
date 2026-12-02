@extends('mes::layouts.app')

@section('title', '消息通知')
@section('sub', '站内通知收件箱')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <span class="badge text-bg-primary">未读 {{ $unread }}</span>
            <span class="text-muted small ms-2">共 {{ $rows->count() }} 条</span>
        </div>
        <form method="post" action="{{ route('mes.office.notifications.read-all') }}">
            @csrf
            <button class="btn btn-sm btn-outline-secondary" type="submit">全部已读</button>
        </form>
    </div>

    @forelse ($rows as $row)
        <div class="mes-card mb-2" style="border-left:4px solid {{ ['info' => '#2563eb', 'success' => '#16a34a', 'warning' => '#d97706', 'danger' => '#dc2626'][$row->level] ?? '#94a3b8' }}">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="fw-semibold">
                        @if (! $row->read)<span class="badge text-bg-danger me-1">未读</span>@endif
                        {{ $row->title }}
                    </div>
                    @if ($row->body !== '')
                        <div class="text-muted small mt-1">{{ $row->body }}</div>
                    @endif
                    <div class="text-muted small mt-1">来自 {{ $row->from }} · {{ $row->at }}</div>
                </div>
                @if (! $row->read)
                    <form method="post" action="{{ route('mes.office.notifications.read', ['id' => $row->id]) }}">
                        @csrf
                        <button class="btn btn-sm btn-outline-primary" type="submit">标记已读</button>
                    </form>
                @endif
            </div>
        </div>
    @empty
        <div class="mes-card text-muted">暂无通知。管理员可在下方发送一条测试通知。</div>
    @endforelse

    @if ($isAdmin)
        <div class="mes-card mt-3">
            <div class="fw-semibold mb-2">管理员发通知</div>
            <form method="post" action="{{ route('mes.office.notify.send') }}" class="row g-2">
                @csrf
                <div class="col-md-5"><input class="form-control form-control-sm" name="title" placeholder="标题，例如：今日加班安排" required></div>
                <div class="col-md-4"><input class="form-control form-control-sm" name="body" placeholder="正文（可空）"></div>
                <div class="col-md-3">
                    <select class="form-select form-select-sm" name="level">
                        <option value="info">普通</option>
                        <option value="warning">提醒</option>
                        <option value="danger">紧急</option>
                    </select>
                </div>
                <div class="col-12">
                    <div class="small text-muted mb-1">接收人（不选=全员）</div>
                    <select class="form-select form-select-sm" name="targets[]" multiple size="4">
                        @foreach ($members as $m)
                            <option value="{{ $m->id }}">{{ $m->name }}（#{{ $m->id }}）</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <button class="btn btn-sm btn-primary" type="submit">发送通知</button>
                </div>
            </form>
        </div>
    @endif
@endsection
