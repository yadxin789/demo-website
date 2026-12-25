@extends('ec::layouts.app')
@section('title', 'Webhook 事件')
@section('content')
<div class="ec-page-head"><h1>Webhook 事件</h1></div>
<div class="card ec-card mb-3">
    <div class="card-body text-muted small">演示环境记录回调事件样例；签名校验为本地占位，真实平台事件接入预留。</div>
</div>
<div class="card ec-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr>
                <th>接收时间</th><th>平台</th><th>店铺</th><th>事件类型</th><th>状态</th><th>重试</th><th>摘要</th>
            </tr></thead>
            <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row->received_at ?? $row->created_at }}</td>
                    <td>{{ $row->platform_name ?? '—' }}</td>
                    <td>{{ $row->shop_name ?? '—' }}</td>
                    <td>{{ $row->event_type }}</td>
                    <td><span class="badge bg-{{ $row->status === 'handled' ? 'success' : ($row->status === 'failed' ? 'danger' : 'warning') }}">{{ $row->status }}</span></td>
                    <td>{{ $row->retries }}</td>
                    <td class="text-muted small">{{ mb_substr((string) $row->payload_summary, 0, 60) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-5">暂无 Webhook 事件</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if (method_exists($rows, 'links'))
        <div class="card-footer bg-white border-top-0">{{ $rows->links() }}</div>
    @endif
</div>
@endsection
