@php
    $categoryLabels = \App\Modules\Erp\Support\BomCatalog::CATEGORY_LABELS;
    $total = collect($costByCategory)->sum();
    $total = $total > 0 ? $total : 0;
    $target = (float) ($bom->target_qty ?: 1);
@endphp

<div class="row g-3">
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header">成本结构（目标产量 {{ rtrim(rtrim(number_format($target, 4, '.', ''), '0'), '.') }}）</div>
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">成本合计</span>
                    <span class="fs-5 fw-semibold">{{ number_format($subtotal, 2) }}</span>
                </div>
                <div class="small text-muted mb-3">缺价 {{ $missing }} 行（缺价按 0 计，不计入合计）</div>
                @foreach ($categoryLabels as $key => $label)
                    @php
                        $amount = (float) ($costByCategory[$key] ?? 0);
                        $ratio = $total > 0 ? $amount / $total * 100 : 0;
                    @endphp
                    <div class="mb-2">
                        <div class="d-flex justify-content-between small">
                            <span>{{ $label }}</span>
                            <span>{{ number_format($amount, 2) }} <span class="text-muted">({{ number_format($ratio, 1) }}%)</span></span>
                        </div>
                        <div class="progress" style="height: 8px">
                            <div class="progress-bar" style="width: {{ round($ratio) }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header">成本明细（Top 20，按金额降序）</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="table-light"><tr><th>行</th><th>物料</th><th>需求量</th><th>单价</th><th>金额</th><th>占比</th></tr></thead>
                    <tbody>
                        @php
                            $rows = $bom->lines->map(function ($line) use ($costLines) {
                                $cost = $costLines[$line->id] ?? null;
                                return ['line' => $line, 'cost' => $cost];
                            })->sortByDesc(fn ($row) => (float) ($row['cost']['amount'] ?? 0))->take(20);
                        @endphp
                        @forelse ($rows as $row)
                            @php $cost = $row['cost']; $line = $row['line']; @endphp
                            <tr>
                                <td class="small text-muted">{{ $line->line_no }}</td>
                                <td class="small">
                                    {{ $line->material->name ?? ($line->attrs['name'] ?? $line->value) }}
                                    <div class="text-muted font-monospace">{{ $line->material->material_code ?? '待建料号' }}</div>
                                </td>
                                <td class="small">{{ $cost ? rtrim(rtrim(number_format((float) $cost['qty'], 4, '.', ''), '0'), '.') : '-' }}</td>
                                <td class="small">{{ $cost && ! $cost['missing'] ? number_format((float) $cost['unit_price'], 3) : '缺价' }}</td>
                                <td class="small">{{ $cost && ! $cost['missing'] ? number_format((float) $cost['amount'], 2) : '-' }}</td>
                                <td class="small text-muted">{{ $cost && ! $cost['missing'] && $subtotal > 0 ? number_format((float) $cost['amount'] / $subtotal * 100, 1) . '%' : '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">暂无数据。</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
