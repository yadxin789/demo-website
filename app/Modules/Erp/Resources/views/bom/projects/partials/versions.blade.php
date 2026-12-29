@php
    $events = app(\App\Modules\Erp\Services\Bom\BomEcnService::class)->timeline($bom);
@endphp

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>版本快照</span>
                @can('bom.edit')
                    <form method="POST" action="{{ route('erp.bom.projects.snapshot', $bom) }}">@csrf<button class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-camera me-1"></i>生成快照</button></form>
                @endcan
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th>版本</th><th>条目</th><th>成本</th><th>校验和</th><th>生成时间</th><th>操作</th></tr></thead>
                    <tbody>
                        @forelse ($snapshots as $snapshot)
                            <tr>
                                <td class="small font-monospace">{{ $snapshot->version }}</td>
                                <td class="small">{{ count($snapshot->items()) }}</td>
                                <td class="small">{{ number_format((float) ($snapshot->meta['cost']['total'] ?? 0), 2) }}</td>
                                <td class="small text-muted font-monospace">{{ substr((string) $snapshot->checksum, 0, 10) }}…</td>
                                <td class="small text-muted">{{ $snapshot->created_at?->format('Y-m-d H:i') }}</td>
                                <td><a class="btn btn-sm btn-outline-secondary" href="{{ route('erp.bom.compare', ['bom' => $bom, 'from' => $snapshot->id]) }}">对比</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">还没有快照。发布或 ECN 生效会自动留档。</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if (($bom->status === \App\Modules\Erp\Models\Bom\BomHeader::STATUS_RELEASED) || ($bom->status === \App\Modules\Erp\Models\Bom\BomHeader::STATUS_ARCHIVED))
                <div class="card-footer small text-muted">
                    已发布工程为只读：清单变更请到"变更 ECN"提交，生效后自动升版并生成新快照。
                </div>
            @endif
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header">时间轴（快照 + 变更）</div>
            <div class="card-body">
                <ul class="list-unstyled mb-0 small">
                    @forelse ($events as $event)
                        <li class="d-flex gap-2 pb-2 border-bottom mb-2">
                            <i class="fa-solid {{ $event['type'] === 'snapshot' ? 'fa-camera text-primary' : 'fa-code-branch text-warning' }} mt-1"></i>
                            <div>
                                <div class="fw-semibold">{{ $event['title'] }}</div>
                                <div class="text-muted">{{ $event['detail'] }}</div>
                                <div class="text-muted">{{ $event['at']?->format('Y-m-d H:i') }}</div>
                            </div>
                        </li>
                    @empty
                        <li class="text-muted">暂无版本事件。</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</div>
