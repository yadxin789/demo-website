@extends('ec::layouts.app')
@section('title', 'API 调用日志')
@section('content')
<div class="ec-page-head"><h1>API 调用日志</h1></div>
<div class="card ec-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr>
                <th>时间</th><th>平台</th><th>店铺</th><th>方向</th><th>适配器</th><th>方法</th>
                <th>状态</th><th>耗时</th><th class="text-end">详情</th>
            </tr></thead>
            <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row->created_at }}</td>
                    <td>{{ $row->platform_name ?? '—' }}</td>
                    <td>{{ $row->shop_name ?? '—' }}</td>
                    <td>{{ $row->direction }}</td>
                    <td>{{ $row->adapter }}</td>
                    <td>{{ $row->method }}</td>
                    <td><span class="badge bg-{{ $row->status === 'success' ? 'success' : 'danger' }}">{{ $row->status }}</span></td>
                    <td>{{ $row->duration_ms }} ms</td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="{{ route('ec.connector.log.show', $row->id) }}">查看</a></td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-center text-muted py-5">暂无调用日志</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if (method_exists($rows, 'links'))
        <div class="card-footer bg-white border-top-0">{{ $rows->links() }}</div>
    @endif
</div>
@endsection
