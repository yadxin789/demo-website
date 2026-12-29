@extends('erp::layouts.admin')

@section('title', '版本对比 · ' . $bom->bom_code)

@section('content')
<div class="card mb-3">
    <div class="card-body">
        <form class="row g-2 align-items-end" method="GET">
            <div class="col-md-4">
                <label class="form-label small">基准快照</label>
                <select name="from" class="form-select form-select-sm">
                    @foreach ($snapshots as $snapshot)
                        <option value="{{ $snapshot->id }}" @selected($from && $from->id === $snapshot->id)>{{ $snapshot->version }} · {{ $snapshot->created_at?->format('Y-m-d H:i') }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small">对比对象</label>
                <select name="to" class="form-select form-select-sm">
                    <option value="0" @selected(! $toSnapshot)>当前清单（{{ $bom->version }}）</option>
                    @foreach ($snapshots as $snapshot)
                        <option value="{{ $snapshot->id }}" @selected($toSnapshot && $toSnapshot->id === $snapshot->id)>{{ $snapshot->version }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-primary btn-sm w-100">对比</button></div>
            <div class="col-md-2 text-end">
                <a href="{{ route('erp.bom.projects.show', ['bom' => $bom, 'tab' => 'versions']) }}" class="btn btn-outline-secondary btn-sm w-100">版本列表</a>
            </div>
        </form>
        @if ($integrity === false)
            <div class="alert alert-danger mt-3 mb-0 py-2 small">该快照内容指纹不一致，可能被外部修改过，请以校验和为准。</div>
        @endif
    </div>
</div>

@if (! $from)
    <div class="alert alert-info">还没有快照。先到"版本/快照"生成一份，或发布工程后自动留档。</div>
@else
    <div class="row g-3 mb-1">
        <div class="col-md-3"><div class="card"><div class="card-body py-2"><div class="small text-muted">新增条目</div><div class="fs-5 fw-semibold text-success">{{ count($diff['added']) }}</div></div></div></div>
        <div class="col-md-3"><div class="card"><div class="card-body py-2"><div class="small text-muted">删除条目</div><div class="fs-5 fw-semibold text-danger">{{ count($diff['removed']) }}</div></div></div></div>
        <div class="col-md-3"><div class="card"><div class="card-body py-2"><div class="small text-muted">字段变更</div><div class="fs-5 fw-semibold text-warning">{{ count($diff['changed']) }}</div></div></div></div>
        <div class="col-md-3"><div class="card"><div class="card-body py-2"><div class="small text-muted">成本变化</div><div class="fs-5 fw-semibold">{{ number_format($diff['totals']['from'], 2) }} → {{ number_format($diff['totals']['to'], 2) }}</div></div></div></div>
    </div>

    <div class="card mb-3">
        <div class="card-header text-success">新增（{{ count($diff['added']) }}）</div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead class="table-light"><tr><th>行</th><th>物料</th><th>位号</th><th>用量</th><th>单价</th></tr></thead>
                <tbody>
                    @forelse ($diff['added'] as $row)
                        <tr class="table-success">
                            <td class="small">{{ $row['line_no'] ?? '-' }}</td>
                            <td class="small">{{ $row['part_number'] ?? '' }} {{ $row['name'] ?? '' }}</td>
                            <td class="small font-monospace">{{ implode(',', (array) ($row['designators'] ?? [])) }}</td>
                            <td class="small">{{ $row['quantity'] ?? '' }}</td>
                            <td class="small">{{ $row['unit_price'] ?? '缺价' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="small text-muted text-center py-3">无</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header text-danger">删除（{{ count($diff['removed']) }}）</div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead class="table-light"><tr><th>行</th><th>物料</th><th>位号</th><th>用量</th><th>单价</th></tr></thead>
                <tbody>
                    @forelse ($diff['removed'] as $row)
                        <tr class="table-danger">
                            <td class="small">{{ $row['line_no'] ?? '-' }}</td>
                            <td class="small">{{ $row['part_number'] ?? '' }} {{ $row['name'] ?? '' }}</td>
                            <td class="small font-monospace">{{ implode(',', (array) ($row['designators'] ?? [])) }}</td>
                            <td class="small">{{ $row['quantity'] ?? '' }}</td>
                            <td class="small">{{ $row['unit_price'] ?? '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="small text-muted text-center py-3">无</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header text-warning">参数变更（{{ count($diff['changed']) }}）</div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead class="table-light"><tr><th>行</th><th>位号</th><th>字段</th><th>原值</th><th>新值</th></tr></thead>
                <tbody>
                    @forelse ($diff['changed'] as $change)
                        <tr class="table-warning">
                            <td class="small">{{ $change['line_no'] ?? '-' }}</td>
                            <td class="small font-monospace">{{ implode(',', (array) ($change['designators'] ?? [])) }}</td>
                            <td class="small">{{ $change['field'] }}</td>
                            <td class="small text-muted">{{ is_array($change['from']) ? implode(',', $change['from']) : ($change['from'] ?? '-') }}</td>
                            <td class="small fw-semibold">{{ is_array($change['to']) ? implode(',', $change['to']) : ($change['to'] ?? '-') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="small text-muted text-center py-3">无</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
