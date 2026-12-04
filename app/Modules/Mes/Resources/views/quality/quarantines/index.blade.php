@extends('mes::layouts.app')

@section('title', '不合格品隔离')
@section('sub', '判定不合格的批次与不良品进 RED 隔离区，MRB 评审后定处置')

@section('content')
    @php
        $canManage = auth('mes')->user()?->can('quality.quarantine.create');
    @endphp
    <div class="mes-kpis">
        <div class="mes-kpi {{ $stat['quarantined'] > 0 ? 'bad' : '' }}">
            <div class="lbl">隔离中</div>
            <div class="num">{{ $stat['quarantined'] }}</div>
            <div class="hint">等送评审</div>
        </div>
        <div class="mes-kpi orange">
            <div class="lbl">评审中</div>
            <div class="num">{{ $stat['reviewing'] }}</div>
            <div class="hint">MRB 还没结论</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">在隔离数量</div>
            <div class="num">{{ rtrim(rtrim(number_format($stat['qty'], 3), '0'), '.') }}</div>
            <div class="hint">件（未结案合计）</div>
        </div>
        <div class="mes-kpi ok">
            <div class="lbl">本月已处置</div>
            <div class="num">{{ $stat['closed_month'] }}</div>
            <div class="hint">返工 / 让步 / 报废 / 放行</div>
        </div>
    </div>

    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:14px">
            <form method="get" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center">
                <input name="q" value="{{ $q }}" class="form-control form-control-sm" style="width:200px" placeholder="隔离单号 / 批次 / 不良码 / 工单">
                <select name="status" class="form-select form-select-sm" style="width:140px">
                    <option value="">全部状态</option>
                    @foreach ($statuses as $key => $label)
                        <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="btn btn-sm btn-outline-secondary">查询</button>
                @if ($q !== '' || $status !== '')
                    <a href="{{ route('mes.quality.quarantines.index') }}" class="btn btn-sm btn-link">重置</a>
                @endif
            </form>
            <div style="display:flex; gap:8px">
                <a href="{{ route('mes.quality.mrb.index') }}" class="btn btn-sm btn-outline-secondary">MRB 评审记录</a>
                @if ($canManage)
                    <a href="{{ route('mes.quality.quarantines.create') }}" class="btn btn-sm btn-primary">+ 隔离登记</a>
                @endif
            </div>
        </div>

        <table class="mes-table" style="font-size:13px">
            <thead>
            <tr>
                <th>隔离单</th>
                <th>来源 / 批次</th>
                <th>工单 / 产品</th>
                <th>不良码</th>
                <th class="num">数量</th>
                <th>库位</th>
                <th class="num">隔离天数</th>
                <th>状态</th>
                <th>操作</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($list as $q2)
                <tr>
                    <td style="font-family:ui-monospace,Consolas,monospace">
                        <a href="{{ route('mes.quality.quarantines.show', $q2) }}" style="color:#16233f">{{ $q2->quarantine_no }}</a>
                        <div style="font-size:11px; color:#8a97a8">{{ $q2->quarantined_at?->format('m-d H:i') }}</div>
                    </td>
                    <td>
                        <span class="mes-badge b-draft">{{ ['defect' => '不良', 'inspection' => '检验', 'lot' => '批次', 'manual' => '手工'][$q2->source_type] ?? $q2->source_type }}</span>
                        @if ($q2->lot_no)
                            <div style="font-family:ui-monospace,Consolas,monospace; font-size:12px; margin-top:2px">{{ $q2->lot_no }}</div>
                        @endif
                    </td>
                    <td>
                        @if ($q2->workOrder)
                            <a href="{{ route('mes.work-orders.show', $q2->work_order_id) }}" style="color:#16233f">{{ $q2->workOrder->order_no }}</a>
                            <div style="color:#8a97a8; font-size:12px">{{ $q2->workOrder->product?->name }}</div>
                        @else
                            <span style="color:#a8b3c1">—</span>
                        @endif
                    </td>
                    <td style="font-family:ui-monospace,Consolas,monospace; font-size:12px">{{ $q2->defect_code ?: '—' }}</td>
                    <td class="num" style="color:#c92a2a">
                        {{ rtrim(rtrim(number_format((float) $q2->qty, 3), '0'), '.') }}{{ $q2->unit }}
                    </td>
                    <td><span class="mes-badge b-bad">{{ $q2->location }}</span></td>
                    <td class="num">{{ $q2->ageDays() }}</td>
                    <td>
                        <span class="mes-badge {{ $q2->status === 'quarantined' ? 'b-bad' : ($q2->status === 'reviewing' ? 'b-progress' : ($q2->status === 'scrap' ? 'b-bad' : ($q2->status === 'released' ? 'b-done' : 'b-released'))) }}">
                            {{ $q2->statusLabel() }}
                        </span>
                    </td>
                    <td>
                        <a href="{{ route('mes.quality.quarantines.show', $q2) }}" class="btn btn-sm btn-outline-primary">
                            {{ $q2->isFinal() ? '查看' : '处置' }}
                        </a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="9"><div class="mes-empty">隔离区是空的。检验判不合格、或登记不良后，会自动生成隔离单。</div></td></tr>
            @endforelse
            </tbody>
        </table>

        <div style="margin-top:14px">{{ $list->links() }}</div>
    </div>
@endsection

