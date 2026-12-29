@php
    $line = $node['line'];
    $depth = $node['depth'];
    $cost = $costLines[$line->id] ?? null;
@endphp
<tr>
    <td>
        <div class="d-flex align-items-center" style="padding-left: {{ ($depth - 1) * 20 }}px">
            @if ($depth > 1)<i class="fa-solid fa-turn-up fa-rotate-90 text-muted me-1 small"></i>@endif
            <span class="text-muted small me-2">{{ $line->line_no }}</span>
            <span>{{ $line->material->name ?? ($line->attrs['name'] ?? $line->value) }}</span>
            @if ($line->is_critical)<span class="badge bg-danger-subtle text-danger-emphasis ms-1">关键</span>@endif
        </div>
        <div class="small text-muted font-monospace" style="padding-left: {{ ($depth - 1) * 20 + 34 }}px">{{ $line->material->material_code ?? '待建料号' }}</div>
    </td>
    <td class="small">{{ $categoryLabels[$line->category] ?? $line->category }}</td>
    <td class="small">{{ rtrim(rtrim(number_format((float) $line->qty_per, 4, '.', ''), '0'), '.') }} {{ $line->unit }}</td>
    <td class="small font-monospace">{{ \Illuminate\Support\Str::limit($line->designatorText(), 26) ?: '-' }}</td>
    <td class="small">{{ $cost && !$cost['missing'] ? number_format((float) $cost['unit_price'], 3) : '—' }}</td>
    <td class="small">{{ $cost && !$cost['missing'] ? number_format((float) $cost['amount'], 2) : '缺价' }}</td>
    <td class="small text-muted">{{ \Illuminate\Support\Str::limit((string) $line->notes, 20) ?: '-' }}</td>
</tr>
@foreach ($node['children'] as $child)
    @include('erp::bom.projects.partials.tree-node', ['node' => $child, 'categoryLabels' => $categoryLabels, 'costLines' => $costLines])
@endforeach
