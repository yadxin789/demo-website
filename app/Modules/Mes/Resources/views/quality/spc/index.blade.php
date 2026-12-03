@extends('mes::layouts.app')

@section('title', 'SPC 统计过程控制')
@section('sub', 'X̄-R 控制图 · Cp/Cpk 过程能力 · 不良柏拉图 · 超限告警')

@push('styles')
    <style>
        .chart { width: 100%; height: 260px; display: block; }
        .chart.small { height: 200px; }
        .chart .grid { stroke: #e3ebf5; stroke-width: 1; }
        .chart .axis { stroke: #cfd9e6; stroke-width: 1.5; }
        .chart .line { fill: none; stroke: #1677b8; stroke-width: 2.5; stroke-linejoin: round; }
        .chart .dot { fill: #35c2f0; stroke: #fff; stroke-width: 1.5; }
        .chart .dot.bad { fill: #e03131; }
        .chart .lim { stroke: #ff8a2b; stroke-width: 1.2; stroke-dasharray: 6 4; }
        .chart .cl { stroke: #1677b8; stroke-width: 1.2; stroke-dasharray: 10 4; }
        .chart .spec { stroke: #c92a2a; stroke-width: 1.2; stroke-dasharray: 3 3; }
        .chart text { font-size: 11px; fill: #8a97a8; font-family: ui-monospace, Consolas, monospace; }
        .dbar { display: flex; align-items: center; gap: 10px; margin-bottom: 9px; }
        .dbar .nm { width: 118px; font-size: 13px; }
        .dbar .track { flex: 1; height: 14px; background: #eef2f8; border-radius: 8px; overflow: hidden; }
        .dbar .fill { height: 100%; background: linear-gradient(90deg, #ff8a2b, #ff5b5b); border-radius: 8px; }
        .dbar .v { width: 150px; text-align: right; font-size: 12px; font-variant-numeric: tabular-nums; color: #4a5568; }
        .mini { font-size: 12px; color: #8a97a8; }
        .cap-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; }
        .cap-box { background: #f7f9fc; border: 1px solid #e6edf6; border-radius: 10px; padding: 10px 12px; }
        .cap-box .k { font-size: 12px; color: #8a97a8; }
        .cap-box .v { font-size: 20px; font-weight: 600; color: #16233f; font-variant-numeric: tabular-nums; }
        .rule-chip { display: inline-block; background: #fff4e6; color: #b35c00; border: 1px solid #ffd8a8; border-radius: 999px; padding: 2px 10px; font-size: 12px; margin: 0 8px 8px 0; }
        .wo-grid { display: grid; grid-template-columns: 1.35fr 1fr; gap: 16px; }
        @media (max-width: 1100px) { .wo-grid { grid-template-columns: 1fr; } }
    </style>
@endpush

@section('content')
    @php
        $st = $analysis['stats'] ?? [];
        $ch = $analysis['chart'] ?? [];
        $samples = $analysis['samples'] ?? [];
        $openAlarms = $alarms->where('status', 'open')->count();
        $fmt = fn ($v, $d = 2) => $v === null ? '—' : number_format((float) $v, $d);
    @endphp

    <div class="mes-kpis">
        <div class="mes-kpi">
            <div class="lbl">样本数</div>
            <div class="num">{{ $st['count'] ?? 0 }}<small>点</small></div>
            <div class="hint">近 {{ $days }} 天 · {{ $ch['groups'] ?? 0 }} 个完整子组</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">过程均值</div>
            <div class="num">{{ $fmt($st['mean'] ?? null, 3) }}</div>
            <div class="hint">σ(整体) {{ $fmt($st['sd'] ?? null, 3) }}</div>
        </div>
        <div class="mes-kpi {{ ($st['cpk'] ?? null) !== null && $st['cpk'] < 1 ? 'bad' : (($st['cpk'] ?? null) !== null && $st['cpk'] < 1.33 ? 'orange' : 'ok') }}">
            <div class="lbl">Cpk</div>
            <div class="num">{{ $fmt($st['cpk'] ?? null) }}</div>
            <div class="hint">{{ ($st['cpk'] ?? null) === null ? '缺双边规格或样本不足' : ($st['cpk'] >= 1.33 ? '过程能力充足' : ($st['cpk'] >= 1 ? '临界，需改善' : '不足，需停线分析')) }}</div>
        </div>
        <div class="mes-kpi {{ $openAlarms > 0 ? 'bad' : 'ok' }}">
            <div class="lbl">待确认告警</div>
            <div class="num">{{ $openAlarms }}</div>
            <div class="hint">近 {{ $days }} 天 · 超规格点 {{ $st['out_of_spec'] ?? 0 }} 个</div>
        </div>
    </div>

    <div class="mes-card">
        <form method="get" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap; margin-bottom:12px">
            <select name="metric" class="form-select form-select-sm" style="width:300px">
                @forelse ($metrics as $m)
                    <option value="{{ $m['key'] }}" @selected(($metric['key'] ?? '') === $m['key'])>
                        {{ $m['template_code'] }} · {{ $m['item'] }}@if($m['unit'])（{{ $m['unit'] }}）@endif
                    </option>
                @empty
                    <option value="">没有可分析的数值型检验项</option>
                @endforelse
            </select>
            <select name="days" class="form-select form-select-sm" style="width:120px">
                @foreach ([7 => '近 7 天', 14 => '近 14 天', 30 => '近 30 天', 90 => '近 90 天'] as $d => $label)
                    <option value="{{ $d }}" @selected($days === $d)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="subgroup" class="form-select form-select-sm" style="width:140px">
                @foreach ([3, 4, 5, 7, 10] as $n)
                    <option value="{{ $n }}" @selected($subgroup === $n)>子组 n={{ $n }}</option>
                @endforeach
            </select>
            <button class="btn btn-sm btn-primary">重新计算</button>
            <span class="mini" style="margin-left:6px">规格：
                @if ($metric)
                    {{ $metric['lsl'] !== null ? 'LSL '.$metric['lsl'] : 'LSL —' }} /
                    {{ $metric['usl'] !== null ? 'USL '.$metric['usl'] : 'USL —' }}
                @else
                    —
                @endif
            </span>
        </form>

        @if (! $metric)
            <div class="mes-empty">检验模板里还没有可做 SPC 的数值项（需配 min / max 或数字标准）。先到「检验模板」补规格。</div>
        @elseif (($st['count'] ?? 0) === 0)
            <div class="mes-empty">「{{ $metric['item'] }}」在近 {{ $days }} 天没有数值型实测值。先在检验单里录入实测值，图表会自动生成。</div>
        @else
            <div class="mini" style="margin-bottom:8px">
                控制图口径：
                @if (($ch['mode'] ?? '') === 'xbar-r')
                    X̄-R 图，每 {{ $ch['subgroup'] }} 个连续检验为一个子组，共 {{ $ch['groups'] }} 组
                @else
                    单值-移动极差图（样本不足两个完整子组时自动退化），σ 取整体样本标准差
                @endif
                ；虚线为控制限与中心线，红色点线为规格上下限。
            </div>

            <div class="wo-grid">
                <div>
                    <div style="font-weight:600; margin:6px 0 4px">X̄ 控制图（{{ $metric['item'] }}@if($metric['unit'])，{{ $metric['unit'] }}@endif</div>
                    @php
                        $pts = $ch['points'] ?? [];
                        $ucl = (float) ($ch['ucl'] ?? 0); $lcl = (float) ($ch['lcl'] ?? 0); $cl = (float) ($ch['center'] ?? 0);
                        $cand = array_merge($pts, [$ucl, $lcl, $cl]);
                        if ($metric['lsl'] !== null) { $cand[] = (float) $metric['lsl']; }
                        if ($metric['usl'] !== null) { $cand[] = (float) $metric['usl']; }
                        $lo = min($cand); $hi = max($cand);
                        if ($hi - $lo < 1e-9) { $hi = $lo + 1; }
                        $pad = ($hi - $lo) * 0.12; $lo -= $pad; $hi += $pad;
                        $Y = fn ($v) => 230 - (($v - $lo) / ($hi - $lo)) * 190;
                        $X = fn ($i) => 70 + ($i * (880 / max(1, count($pts) - 1)));
                        $poly = implode(' ', array_map(fn ($i, $v) => round($X($i)).','.round($Y((float) $v)), array_keys($pts), $pts));
                    @endphp
                    <svg class="chart" viewBox="0 0 1000 260" preserveAspectRatio="none">
                        <line class="grid" x1="40" y1="40" x2="960" y2="40"></line>
                        <line class="grid" x1="40" y1="135" x2="960" y2="135"></line>
                        <line class="axis" x1="40" y1="230" x2="960" y2="230"></line>
                        <line class="lim" x1="50" y1="{{ $Y($ucl) }}" x2="960" y2="{{ $Y($ucl) }}"></line>
                        <line class="cl" x1="50" y1="{{ $Y($cl) }}" x2="960" y2="{{ $Y($cl) }}"></line>
                        <line class="lim" x1="50" y1="{{ $Y($lcl) }}" x2="960" y2="{{ $Y($lcl) }}"></line>
                        @if ($metric['usl'] !== null)
                            <line class="spec" x1="50" y1="{{ $Y((float) $metric['usl']) }}" x2="960" y2="{{ $Y((float) $metric['usl']) }}"></line>
                        @endif
                        @if ($metric['lsl'] !== null)
                            <line class="spec" x1="50" y1="{{ $Y((float) $metric['lsl']) }}" x2="960" y2="{{ $Y((float) $metric['lsl']) }}"></line>
                        @endif
                        <text x="8" y="{{ round($Y($ucl)) + 4 }}">UCL {{ $fmt($ucl, 3) }}</text>
                        <text x="8" y="{{ round($Y($cl)) + 4 }}">CL {{ $fmt($cl, 3) }}</text>
                        <text x="8" y="{{ round($Y($lcl)) + 4 }}">LCL {{ $fmt($lcl, 3) }}</text>
                        @if (count($pts) > 1)
                            <polyline class="line" points="{{ $poly }}"></polyline>
                        @endif
                        @foreach ($pts as $i => $v)
                            <circle class="dot {{ ((float) $v > $ucl || (float) $v < $lcl) ? 'bad' : '' }}" cx="{{ round($X($i)) }}" cy="{{ round($Y((float) $v)) }}" r="{{ count($pts) > 40 ? 3 : 4 }}"></circle>
                        @endforeach
                        <text x="70" y="252">{{ $samples[0]['at'] ?? '' }}</text>
                        <text x="880" y="252">{{ $samples[count($samples) - 1]['at'] ?? '' }}</text>
                    </svg>
                </div>

                <div class="mes-card" style="margin:0; box-shadow:none; border:1px solid #e6edf6">
                    <div style="font-weight:600; margin-bottom:10px">过程能力</div>
                    <div class="cap-grid">
                        <div class="cap-box"><div class="k">Cp</div><div class="v">{{ $fmt($st['cp'] ?? null) }}</div></div>
                        <div class="cap-box"><div class="k">Cpk</div><div class="v">{{ $fmt($st['cpk'] ?? null) }}</div></div>
                        <div class="cap-box"><div class="k">Ppk</div><div class="v">{{ $fmt($st['ppk'] ?? null) }}</div></div>
                        <div class="cap-box"><div class="k">σ（组内）</div><div class="v">{{ $fmt($st['sigma_within'] ?? null, 3) }}</div></div>
                    </div>
                    <table class="mes-table" style="font-size:12px; margin-top:12px">
                        <tbody>
                        <tr><td>最小 / 最大</td><td class="num">{{ $fmt($st['min'] ?? null, 3) }} / {{ $fmt($st['max'] ?? null, 3) }}</td></tr>
                        <tr><td>规格下限 LSL</td><td class="num">{{ $metric['lsl'] !== null ? $metric['lsl'] : '—' }}</td></tr>
                        <tr><td>规格上限 USL</td><td class="num">{{ $metric['usl'] !== null ? $metric['usl'] : '—' }}</td></tr>
                        <tr><td>超规格点</td><td class="num" style="color:{{ ($st['out_of_spec'] ?? 0) > 0 ? '#c92a2a' : '#a8b3c1' }}">{{ $st['out_of_spec'] ?? 0 }}</td></tr>
                        <tr><td>子组内标准差 σ</td><td class="num">{{ $fmt($st['sigma_within'] ?? null, 4) }}</td></tr>
                        </tbody>
                    </table>
                    <div class="mini" style="margin-top:8px">Cp/Cpk 用组内标准差（R̄/d2），Ppk 用整体标准差；Cpk ≥ 1.33 视为能力充足。</div>
                </div>
            </div>

            <div style="font-weight:600; margin:18px 0 4px">R 控制图（子组极差 / 移动极差）</div>
            @php
                $rPts = $ch['r_points'] ?? [];
                $rUcl = (float) ($ch['r_ucl'] ?? 0); $rLcl = (float) ($ch['r_lcl'] ?? 0); $rCl = (float) ($ch['r_center'] ?? 0);
                $rCand = array_merge($rPts, [$rUcl, $rLcl, $rCl, 0]);
                $rLo = min($rCand); $rHi = max($rCand);
                if ($rHi - $rLo < 1e-9) { $rHi = $rLo + 1; }
                $rPad = ($rHi - $rLo) * 0.12; $rLo -= $rPad; $rHi += $rPad;
                $RY = fn ($v) => 175 - (($v - $rLo) / ($rHi - $rLo)) * 130;
                $RX = fn ($i) => 70 + ($i * (880 / max(1, count($rPts) - 1)));
                $rPoly = implode(' ', array_map(fn ($i, $v) => round($RX($i)).','.round($RY((float) $v)), array_keys($rPts), $rPts));
            @endphp
            <svg class="chart small" viewBox="0 0 1000 200" preserveAspectRatio="none">
                <line class="grid" x1="40" y1="30" x2="960" y2="30"></line>
                <line class="grid" x1="40" y1="100" x2="960" y2="100"></line>
                <line class="axis" x1="40" y1="175" x2="960" y2="175"></line>
                <line class="lim" x1="50" y1="{{ $RY($rUcl) }}" x2="960" y2="{{ $RY($rUcl) }}"></line>
                <line class="cl" x1="50" y1="{{ $RY($rCl) }}" x2="960" y2="{{ $RY($rCl) }}"></line>
                @if ($rLcl > 0)
                    <line class="lim" x1="50" y1="{{ $RY($rLcl) }}" x2="960" y2="{{ $RY($rLcl) }}"></line>
                @endif
                <text x="8" y="{{ round($RY($rUcl)) + 4 }}">UCL {{ $fmt($rUcl, 3) }}</text>
                <text x="8" y="{{ round($RY($rCl)) + 4 }}">R̄ {{ $fmt($rCl, 3) }}</text>
                @if (count($rPts) > 1)
                    <polyline class="line" points="{{ $rPoly }}"></polyline>
                @endif
                @foreach ($rPts as $i => $v)
                    <circle class="dot {{ ((float) $v > $rUcl) ? 'bad' : '' }}" cx="{{ round($RX($i)) }}" cy="{{ round($RY((float) $v)) }}" r="3.5"></circle>
                @endforeach
            </svg>

            <div style="margin-top:10px">
                <div class="mini" style="margin-bottom:6px">判异规则（自动扫描，命中即列出）</div>
                @forelse ($analysis['rules'] as $rule)
                    <span class="rule-chip">{{ $rule }}</span>
                @empty
                    <span class="mini">未命中判异规则，过程处于统计受控状态。</span>
                @endforelse
            </div>
        @endif
    </div>

    <div class="wo-grid">
        <div class="mes-card">
            <div style="font-weight:600; margin-bottom:12px">不良柏拉图（近 {{ $days }} 天，按数量降序）</div>
            @php $maxQty = max(1, (float) $pareto->max('qty')); @endphp
            @forelse ($pareto as $p)
                <div class="dbar">
                    <div class="nm">{{ $p->label }}</div>
                    <div class="track"><div class="fill" style="width: {{ max(2, round($p->qty / $maxQty * 100)) }}%"></div></div>
                    <div class="v">{{ number_format($p->qty, 0) }} 件 · {{ number_format($p->pct, 1) }}% · 累计 {{ number_format($p->cum, 1) }}%</div>
                </div>
            @empty
                <div class="mes-empty">区间内没有不良记录。</div>
            @endforelse
            <div class="mini" style="margin-top:6px">累计占比超过 80% 的少数几类不良，就是本周改善的主攻方向。</div>
        </div>

        <div class="mes-card">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px">
                <div style="font-weight:600">超限告警</div>
                <span class="mini">未确认 {{ $openAlarms }} 条</span>
            </div>
            <table class="mes-table" style="font-size:12px">
                <thead><tr><th>时间</th><th>检验单 / 项目</th><th class="num">实测</th><th>类型</th><th>状态</th></tr></thead>
                <tbody>
                @forelse ($alarms as $a)
                    <tr>
                        <td style="color:#6b7a90">{{ $a->created_at?->format('m-d H:i') }}</td>
                        <td>
                            {{ $a->inspection_no }}
                            <div style="color:#8a97a8">{{ $a->item_name }}</div>
                            <div class="mini">{{ $a->message }}</div>
                        </td>
                        <td class="num" style="color:{{ $a->rule === 'spec' ? '#c92a2a' : '#b35c00' }}">{{ rtrim(rtrim(number_format($a->value, 4, '.', ''), '0'), '.') }}</td>
                        <td><span class="mes-badge {{ $a->rule === 'spec' ? 'b-bad' : 'b-draft' }}">{{ $a->rule === 'spec' ? '超差' : '失控' }}</span></td>
                        <td>
                            @if ($a->status === 'open')
                                <span class="mes-badge b-released">待确认</span>
                                @if ($canManage)
                                    <form method="post" action="{{ route('mes.quality.spc.alarms.ack', $a) }}" style="display:inline">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-secondary" style="padding:1px 8px; font-size:11px">确认</button>
                                    </form>
                                @endif
                            @else
                                <span class="mes-badge b-done">已确认</span>
                                <div class="mini">{{ $a->ackUser?->name }} {{ $a->ack_at?->format('m-d H:i') }}</div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="mes-empty">近期没有超限告警。</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
