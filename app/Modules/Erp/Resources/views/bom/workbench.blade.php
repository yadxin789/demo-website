@extends('erp::layouts.admin')

@section('title', 'BOM 工作台')

@section('content')
<div class="row g-3 mb-3">
    @foreach ([
        ['label' => 'BOM 工程', 'value' => $kpis['projects'], 'suffix' => '个', 'icon' => 'fa-diagram-project', 'color' => 'primary'],
        ['label' => '已发布', 'value' => $kpis['released'], 'suffix' => '个', 'icon' => 'fa-circle-check', 'color' => 'success'],
        ['label' => '条目总数', 'value' => $kpis['items'], 'suffix' => '行', 'icon' => 'fa-table-list', 'color' => 'info'],
        ['label' => '缺价条目', 'value' => $kpis['missing_price'], 'suffix' => '行', 'icon' => 'fa-triangle-exclamation', 'color' => 'warning'],
    ] as $card)
    <div class="col-6 col-xl-3">
        <div class="card h-100">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small">{{ $card['label'] }}</div>
                    <div class="fs-3 fw-semibold">{{ number_format($card['value']) }}<span class="fs-6 text-muted ms-1">{{ $card['suffix'] }}</span></div>
                </div>
                <i class="fa-solid {{ $card['icon'] }} fs-2 text-{{ $card['color'] }}"></i>
            </div>
        </div>
    </div>
    @endforeach
</div>

<div class="row g-3">
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>六类子表分布</span>
                <a href="{{ route('erp.bom.projects.index') }}" class="btn btn-sm btn-outline-primary">全部工程</a>
            </div>
            <div class="card-body">
                @php $max = max(1, max($categoryCounts ?: [1])); @endphp
                @foreach ($categoryLabels as $key => $label)
                    @php $count = (int) ($categoryCounts[$key] ?? 0); @endphp
                    <div class="d-flex align-items-center mb-2">
                        <div style="width: 84px" class="small text-muted">{{ $label }}</div>
                        <div class="progress flex-grow-1 me-2" style="height: 12px">
                            <div class="progress-bar bg-primary" style="width: {{ round($count / $max * 100) }}%"></div>
                        </div>
                        <div class="small font-monospace" style="width: 48px; text-align: right">{{ $count }}</div>
                    </div>
                @endforeach
                <div class="row text-center mt-4">
                    <div class="col-4">
                        <div class="text-muted small">阶梯报价</div>
                        <div class="fw-semibold">{{ $kpis['quote_tiers'] }}</div>
                    </div>
                    <div class="col-4">
                        <div class="text-muted small">待审批 ECN</div>
                        <div class="fw-semibold">{{ $kpis['pending_ecn'] }}</div>
                    </div>
                    <div class="col-4">
                        <div class="text-muted small">归档文档</div>
                        <div class="fw-semibold">{{ $kpis['documents'] }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>健康检查{{ $focus ? '：' . $focus->bom_code : '' }}</span>
                @if ($focus)
                    <a href="{{ route('erp.bom.projects.show', ['bom' => $focus, 'tab' => 'health']) }}" class="btn btn-sm btn-outline-secondary">查看全部</a>
                @endif
            </div>
            <div class="card-body">
                @if ($focus)
                    <div class="d-flex gap-2 mb-3">
                        <span class="badge bg-danger-subtle text-danger-emphasis">错误 {{ $focusHealth['error'] }}</span>
                        <span class="badge bg-warning-subtle text-warning-emphasis">警告 {{ $focusHealth['warn'] }}</span>
                        <span class="badge bg-light text-muted">目标产量 {{ rtrim(rtrim(number_format((float) $focus->target_qty, 4, '.', ''), '0'), '.') }}</span>
                        <span class="badge bg-light text-muted">成本 {{ number_format((float) ($focusCost['total'] ?? 0), 2) }}</span>
                    </div>
                    <ul class="list-unstyled small mb-0">
                        @forelse ($focusIssues as $issue)
                            <li class="d-flex gap-2 py-1 border-bottom">
                                <i class="fa-solid {{ $issue['severity'] === 'error' ? 'fa-circle-exclamation text-danger' : 'fa-circle-info text-warning' }} mt-1"></i>
                                <span>{{ $issue['message'] }}</span>
                            </li>
                        @empty
                            <li class="text-muted">没有发现问题。</li>
                        @endforelse
                    </ul>
                @else
                    <p class="text-muted mb-0">还没有进行中的工程。</p>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mt-1">
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header">最近工程</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light"><tr><th>工程</th><th>版本</th><th>状态</th><th>条目</th><th>负责人</th></tr></thead>
                    <tbody>
                        @forelse ($boms as $bom)
                            <tr>
                                <td>
                                    <a href="{{ route('erp.bom.projects.show', $bom) }}" class="fw-semibold text-decoration-none">{{ $bom->bom_code }}</a>
                                    <div class="small text-muted">{{ $bom->name ?: $bom->productLabel() }}</div>
                                </td>
                                <td>{{ $bom->version }}</td>
                                <td><span class="badge bg-{{ $bom->statusBadge() }}">{{ $bom->statusLabel() }}</span></td>
                                <td>{{ $bom->lines_count }}</td>
                                <td class="small">{{ $bom->owner->name ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">暂无 BOM 工程</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>待审批变更</span>
                <a href="{{ route('erp.bom.ecns.index') }}" class="btn btn-sm btn-outline-secondary">变更中心</a>
            </div>
            <ul class="list-group list-group-flush">
                @forelse ($pendingEcns as $ecn)
                    <li class="list-group-item d-flex justify-content-between align-items-start">
                        <div>
                            <a href="{{ route('erp.bom.ecns.show', $ecn) }}" class="text-decoration-none fw-semibold">{{ $ecn->code }}</a>
                            <div class="small text-muted">{{ $ecn->header->bom_code ?? '' }} · {{ $ecn->typeLabel() }} · {{ $ecn->actor->name ?? '' }}</div>
                        </div>
                        <span class="badge bg-warning text-dark">待审批</span>
                    </li>
                @empty
                    <li class="list-group-item text-muted small">没有待审批变更。</li>
                @endforelse
            </ul>
            <div class="card-header border-top">最近归档文档</div>
            <ul class="list-group list-group-flush">
                @forelse ($recentDocuments as $document)
                    <li class="list-group-item d-flex justify-content-between">
                        <div class="small">
                            {{ $document->title }}
                            <div class="text-muted">{{ $document->header->bom_code ?? '-' }} · {{ $document->categoryLabel() }}</div>
                        </div>
                        <span class="small text-muted">{{ $document->sizeLabel() }}</span>
                    </li>
                @empty
                    <li class="list-group-item text-muted small">暂无文档。</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
