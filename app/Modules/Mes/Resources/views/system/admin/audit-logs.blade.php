@extends('mes::layouts.app')

@section('title', '后台 · 审计日志')
@section('sub', '后台配置保存、备份创建下载和缓存清理的只读操作记录；日志不可编辑或删除')

@section('content')
    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px">
            <div style="font-weight:600">操作记录</div>
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.system.users.index') }}">返回后台</a>
        </div>

        <form method="get" class="row g-2 mb-3">
            <div class="col-md-3">
                <select name="action" class="form-select form-select-sm">
                    <option value="">全部动作</option>
                    @foreach ($actionLabels as $key => $label)
                        <option value="{{ $key }}" @selected(request('action') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <input name="keyword" class="form-control form-control-sm" value="{{ request('keyword') }}" placeholder="搜索记录摘要">
            </div>
            <div class="col-md-2">
                <button class="btn btn-sm btn-outline-secondary">筛选</button>
            </div>
        </form>

        <table class="mes-table table mb-0">
            <thead>
            <tr>
                <th>时间</th>
                <th>操作人</th>
                <th>动作</th>
                <th>摘要</th>
                <th>上下文</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($logs as $log)
                <tr>
                    <td>{{ optional($log->created_at)->format('Y-m-d H:i:s') }}</td>
                    <td>{{ $log->actor?->name ?? '系统' }}</td>
                    <td><span class="badge text-bg-light">{{ $actionLabels[$log->action] ?? $log->action }}</span></td>
                    <td>{{ $log->summary }}</td>
                    <td class="small text-muted">{{ $log->context ? json_encode($log->context, JSON_UNESCAPED_UNICODE) : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">暂无审计记录；保存 AI/支付配置、创建或下载备份、清理缓存后会在此留痕。</td></tr>
            @endforelse
            </tbody>
        </table>

        <div class="mt-3">
            {{ $logs->links() }}
        </div>
    </div>
@endsection
