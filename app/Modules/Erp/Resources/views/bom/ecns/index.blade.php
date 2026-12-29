@extends('erp::layouts.admin')

@section('title', '变更中心 ECN')

@section('content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>变更单（共 {{ $ecns->total() }} 条）{{ $bom ? '· ' . $bom->bom_code : '' }}</span>
        @if ($bom)
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('erp.bom.projects.show', ['bom' => $bom, 'tab' => 'ecn']) }}">回到工程</a>
        @endif
    </div>
    <div class="card-body">
        <form class="row g-2 mb-3" method="GET">
            <div class="col-md-3">
                <select name="status" class="form-select form-select-sm">
                    <option value="">全部状态</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-outline-secondary btn-sm w-100">筛选</button></div>
        </form>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-light"><tr><th>ECN 编号</th><th>工程</th><th>类型</th><th>状态</th><th>影响版本</th><th>生效</th><th>申请人</th><th>更新时间</th></tr></thead>
                <tbody>
                    @forelse ($ecns as $ecn)
                        <tr>
                            <td class="small"><a class="text-decoration-none font-monospace" href="{{ route('erp.bom.ecns.show', $ecn) }}">{{ $ecn->code }}</a></td>
                            <td class="small">{{ $ecn->header->bom_code ?? '-' }}</td>
                            <td class="small">{{ $ecn->typeLabel() }}</td>
                            <td><span class="badge bg-{{ $ecn->statusBadge() }}">{{ $ecn->statusLabel() }}</span></td>
                            <td class="small">{{ $ecn->affected_version ?? '-' }}</td>
                            <td class="small">{{ $ecn->modeLabel() }}{{ $ecn->effective_date ? ' · ' . $ecn->effective_date->format('Y-m-d') : '' }}</td>
                            <td class="small">{{ $ecn->actor->name ?? '-' }}</td>
                            <td class="small text-muted">{{ $ecn->updated_at?->format('Y-m-d H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">暂无变更单。</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $ecns->links() }}
    </div>
</div>
@endsection
