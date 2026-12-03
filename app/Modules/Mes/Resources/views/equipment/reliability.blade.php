@extends('mes::layouts.app')

@section('title', '设备可靠性')
@section('sub', 'MTBF / MTTR / 可用率 · 停机原因分布')

@push('styles')
    <style>
        .dbar { display: flex; align-items: center; gap: 10px; margin-bottom: 9px; }
        .dbar .nm { width: 120px; font-size: 13px; }
        .dbar .track { flex: 1; height: 14px; background: #eef2f8; border-radius: 8px; overflow: hidden; }
        .dbar .fill { height: 100%; background: linear-gradient(90deg, #ff8a2b, #ff5b5b); border-radius: 8px; }
        .dbar .v { width: 190px; text-align: right; font-size: 12px; font-variant-numeric: tabular-nums; color: #4a5568; }
        .mini { font-size: 12px; color: #8a97a8; }
        .wo-grid { display: grid; grid-template-columns: 1.3fr 1fr; gap: 16px; }
        @media (max-width: 1100px) { .wo-grid { grid-template-columns: 1fr; } }
    </style>
@endpush

@section('content')
    @php
        $fmt = fn ($v, $d = 1) => $v === null ? '—' : number_format((float) $v, $d);
        $hours = fn ($min) => number_format(((int) $min) / 60, 1);
        $eff = fn ($rp) => in_array($rp->status, ['fixed', 'closed'], true)
            ? ((int) $rp->down_minutes ?: max(0, (int) $rp->created_at?->diffInMinutes($rp->fixed_at)))
            : ((int) $rp->down_minutes ?: max(0, (int) $rp->created_at?->diffInMinutes(now())));
    @endphp

    <div class="mes-kpis">
        <div class="mes-kpi ok">
            <div class="lbl">平均 MTBF</div>
            <div class="num">{{ $fmt($totals['mtbf'] ?? null, 0) }}<small>h</small></div>
            <div class="hint">故障间隔 · 故障 {{ $totals['failures'] }} 次</div>
        </div>
        <div class="mes-kpi {{ ($totals['mttr'] ?? 0) > 4 ? 'orange' : 'ok' }}">
            <div class="lbl">平均 MTTR</div>
            <div class="num">{{ $fmt($totals['mttr'] ?? null) }}<small>h</small></div>
            <div class="hint">平均修复时间</div>
        </div>
        <div class="mes-kpi {{ ($totals['availability'] ?? 100) < 95 ? 'bad' : (($totals['availability'] ?? 100) < 98 ? 'orange' : 'ok') }}">
            <div class="lbl">设备可用率</div>
            <div class="num">{{ $fmt($totals['availability'] ?? null) }}<small>%</small></div>
            <div class="hint">{{ $totals['equipments'] }} 台设备 · 近 {{ $days }} 天</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">停机总时长</div>
            <div class="num">{{ $hours($totals['downtime_minutes'] ?? 0) }}<small>h</small></div>
            <div class="hint">{{ number_format((int) ($totals['downtime_minutes'] ?? 0)) }} 分钟</div>
        </div>
    </div>

    <div class="mes-card">
        <form method="get" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap; margin-bottom:12px">
            <span class="mini">统计窗口</span>
            @foreach ([7 => '近 7 天', 30 => '近 30 天', 90 => '近 90 天'] as $d => $label)
                <a href="?days={{ $d }}" class="btn btn-sm {{ $days === $d ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $label }}</a>
            @endforeach
            <span class="mini" style="margin-left:auto">{{ $from->format('Y-m-d') }} 起 · 口径：故障=报修单，停机取 down_minutes，未闭环按当前时刻累计</span>
        </form>

        <table class="mes-table" style="font-size:13px">
            <thead>
            <tr>
                <th>设备</th>
                <th>工作中心</th>
                <th class="num">故障次数</th>
                <th class="num">停机 (min)</th>
                <th class="num">MTBF (h)</th>
                <th class="num">MTTR (h)</th>
                <th class="num">可用率</th>
                <th>最近故障</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>
                        <a href="{{ route('mes.equipment.show', $row->equipment) }}" style="color:#16233f">{{ $row->equipment->code }}</a>
                        <div class="mini">{{ $row->equipment->name }}</div>
                    </td>
                    <td style="color:#6b7a90">{{ $row->equipment->workCenter?->name ?? '—' }}</td>
                    <td class="num" style="color:{{ $row->failures > 0 ? '#c92a2a' : '#a8b3c1' }}">{{ $row->failures }}</td>
                    <td class="num">{{ number_format($row->downtime_minutes) }}</td>
                    <td class="num">{{ $fmt($row->mtbf, 0) }}</td>
                    <td class="num">{{ $fmt($row->mttr) }}</td>
                    <td class="num" style="color:{{ $row->availability !== null && $row->availability < 95 ? '#c92a2a' : ($row->availability !== null && $row->availability < 98 ? '#b35c00' : '#2b8a3e') }}">
                        {{ $row->availability !== null ? number_format($row->availability, 1).'%' : '—' }}
                    </td>
                    <td style="color:#6b7a90; font-size:12px">
                        @if ($row->last_fault_at)
                            {{ $row->last_fault_at->format('m-d H:i') }}
                            <div>{{ $row->last_reason }}</div>
                        @else
                            <span style="color:#a8b3c1">无故障</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><div class="mes-empty">还没有设备台账。</div></td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mini" style="margin-top:10px">MTBF =（窗口小时 − 停机小时）/ 故障次数；MTTR = 停机小时 / 故障次数；可用率按单台设备窗口内运行占比。</div>
    </div>

    <div class="wo-grid">
        <div class="mes-card">
            <div style="font-weight:600; margin-bottom:12px">停机原因分布（按停机分钟）</div>
            @php $maxMin = max(1, (int) $reasons->max('minutes')); @endphp
            @forelse ($reasons as $r)
                <div class="dbar">
                    <div class="nm">{{ $r->label }}</div>
                    <div class="track"><div class="fill" style="width: {{ max(2, round($r->minutes / $maxMin * 100)) }}%"></div></div>
                    <div class="v">{{ number_format($r->minutes) }} 分 · {{ $r->cases }} 次 · 累计 {{ number_format($r->cum, 0) }}%</div>
                </div>
            @empty
                <div class="mes-empty">窗口内没有停机记录。</div>
            @endforelse
            <div class="mini" style="margin-top:6px">累计占比到 80% 的原因先改：机械与电气通常是主轴、伺服、传感器类。</div>
        </div>

        <div class="mes-card">
            <div style="font-weight:600; margin-bottom:10px">最近报修</div>
            <table class="mes-table" style="font-size:12px">
                <thead><tr><th>设备 / 故障</th><th>原因</th><th class="num">停机</th><th>状态</th></tr></thead>
                <tbody>
                @forelse ($recent as $rp)
                    <tr>
                        <td>
                            <a href="{{ route('mes.equipment.show', $rp->equipment_id) }}" style="color:#16233f">{{ $rp->equipment?->code }}</a>
                            <div class="mini">{{ \Illuminate\Support\Str::limit($rp->fault_desc, 24) }}</div>
                            <div class="mini">{{ $rp->created_at?->format('m-d H:i') }}</div>
                        </td>
                        <td>{{ $rp->reasonLabel() }}</td>
                        <td class="num">{{ number_format($eff($rp)) }} 分</td>
                        <td>
                            <span class="mes-badge {{ in_array($rp->status, ['fixed', 'closed'], true) ? 'b-done' : 'b-progress' }}">
                                {{ ['open' => '未受理', 'handling' => '处理中', 'fixed' => '已修复', 'closed' => '已关单'][$rp->status] ?? $rp->status }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4"><div class="mes-empty">窗口内没有报修。</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
