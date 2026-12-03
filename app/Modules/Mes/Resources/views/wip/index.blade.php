@extends('mes::layouts.app')

@section('title', '在制品 WIP 台账')
@section('sub', '工序在制数量 · 滞留时长 · 超期预警 · 7 日周转趋势')

@php
    $maxTrend = max(1, (float) ($trend->max('qty') ?? 0));
@endphp

@push('styles')
    <style>
        .wip-age { font-weight: 600; }
        .wip-age.ok { color: #1d9d61; }
        .wip-age.warn { color: #c98100; }
        .wip-age.bad { color: #d33; }
        tr.row-bad td { background: #fff5f5; }
        tr.row-warn td { background: #fffaf0; }
        .trend-wrap { display: flex; align-items: flex-end; gap: 10px; height: 150px; padding: 8px 4px 0; }
        .trend-col { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; }
        .trend-bar { width: 100%; max-width: 46px; border-radius: 6px 6px 0 0; background: linear-gradient(180deg, #35c2f0, #1677b8); min-height: 3px; }
        .trend-bar.empty { background: #e6edf5; }
        .trend-qty { font-size: 12px; color: #16233f; font-weight: 600; margin-bottom: 4px; }
        .trend-lbl { font-size: 11px; color: #8593a8; margin-top: 6px; }
    </style>
@endpush

@section('content')
    @include('mes::partials.org-scope-banner')
    <div class="mes-kpis">
        <div class="mes-kpi">
            <div class="lbl">当前在制</div>
            <div class="num">{{ number_format($stat['wip_qty'], 1) }}<small>件</small></div>
            <div class="hint">分布在 {{ $stat['orders'] }} 张工单 / {{ $stat['ops'] }} 道工序</div>
        </div>
        <div class="mes-kpi {{ $stat['overdue'] > 0 ? 'bad' : ($stat['warn'] > 0 ? 'orange' : 'ok') }}">
            <div class="lbl">超期滞留</div>
            <div class="num">{{ $stat['overdue'] }}</div>
            <div class="hint">超 {{ $overdueHours }} 小时 · {{ $warnHours }}–{{ $overdueHours }} 小时提醒 {{ $stat['warn'] }} 道</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">平均滞留</div>
            <div class="num">{{ $stat['avg_dwell'] }}<small>h</small></div>
            <div class="hint">按在制数量加权</div>
        </div>
        <div class="mes-kpi {{ $stat['turnover_days'] === null ? 'ok' : ($stat['turnover_days'] > 5 ? 'orange' : 'ok') }}">
            <div class="lbl">WIP 周转</div>
            <div class="num">{{ $stat['turnover_days'] === null ? '—' : $stat['turnover_days'] }}<small>{{ $stat['turnover_days'] === null ? '' : '天' }}</small></div>
            <div class="hint">当前在制 ÷ 近 7 日日均产出</div>
        </div>
    </div>

    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:8px">
            <div style="font-weight:600">近 7 日 WIP 快照</div>
            @if ($canManage)
                <form method="post" action="{{ route('mes.wip.snapshot') }}">
                    @csrf
                    <button class="btn btn-sm btn-outline-primary">记录今日快照</button>
                </form>
            @endif
        </div>
        <div class="trend-wrap">
            @foreach ($trend as $t)
                <div class="trend-col">
                    <div class="trend-qty">{{ $t['has'] ? $t['qty'] : '—' }}</div>
                    <div class="trend-bar {{ $t['has'] ? '' : 'empty' }}" style="height: {{ $t['has'] ? max(3, round(($t['qty'] / $maxTrend) * 105)) : 3 }}px"></div>
                    <div class="trend-lbl">{{ $t['label'] }}</div>
                </div>
            @endforeach
        </div>
        <div style="font-size:12px; color:#8593a8; margin-top:6px">
            快照每天手动记录一次；没有记录的日期显示为空。趋势用于看 WIP 是否越积越多。
            @if (!empty($orgScoped)) 7 日快照为全厂口径，不受当前组织视角影响。 @endif
        </div>
    </div>

    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:12px">
            <div style="font-weight:600">工序在制明细 <span style="color:#8593a8; font-weight:400; font-size:12px">（{{ $rows->count() }} / {{ $allCount }} 行）</span></div>
            <form method="get" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap">
                <select name="center" class="form-select form-select-sm" style="width:170px">
                    <option value="">全部工作中心</option>
                    @foreach ($centers as $c)
                        <option value="{{ $c['code'] }}" @selected($center === $c['code'])>{{ $c['name'] }}</option>
                    @endforeach
                </select>
                <input name="q" value="{{ $q }}" class="form-control form-control-sm" style="width:180px" placeholder="工单 / 产品 / 工序">
                <label style="font-size:12px; color:#6b7a90; display:flex; align-items:center; gap:4px">
                    <input type="checkbox" name="overdue" value="1" @checked($overdueOnly)> 只看超期
                </label>
                <button class="btn btn-sm btn-outline-secondary">筛选</button>
            </form>
        </div>

        <div style="overflow:auto">
            <table class="mes-table" style="font-size:12px; min-width:920px">
                <thead>
                <tr>
                    <th>工单 / 产品</th>
                    <th>工序</th>
                    <th>工作中心</th>
                    <th class="num">上道完成</th>
                    <th class="num">本道完成</th>
                    <th class="num">在制数量</th>
                    <th>最后活动</th>
                    <th>滞留</th>
                    <th>负责人</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($rows as $r)
                    <tr class="{{ $r['overdue'] ? 'row-bad' : ($r['warn'] ? 'row-warn' : '') }}">
                        <td>
                            <a href="{{ route('mes.work-orders.show', $r['order_id']) }}" style="font-weight:600">{{ $r['order_no'] }}</a>
                            <div style="color:#8593a8; font-size:11px">{{ $r['product_code'] }} · {{ $r['product_name'] }}</div>
                        </td>
                        <td><span class="mes-badge b-draft">{{ $r['op_no'] }}</span> {{ $r['op_name'] }}</td>
                        <td>{{ $r['work_center'] ?? '未指定' }}</td>
                        <td class="num">{{ rtrim(rtrim(number_format($r['upstream_qty'], 3, '.', ''), '0'), '.') }}</td>
                        <td class="num">{{ rtrim(rtrim(number_format($r['done_qty'], 3, '.', ''), '0'), '.') }}</td>
                        <td class="num"><b>{{ rtrim(rtrim(number_format($r['wip_qty'], 3, '.', ''), '0'), '.') }}</b></td>
                        <td>{{ $r['last_activity_at']->format('m-d H:i') }}</td>
                        <td class="wip-age {{ $r['overdue'] ? 'bad' : ($r['warn'] ? 'warn' : 'ok') }}">
                            {{ $r['dwell_hours'] }} h
                            @if ($r['overdue'])
                                <span class="mes-badge b-bad">超期</span>
                            @endif
                        </td>
                        <td>{{ $r['assignee'] ?? '—' }}{{ $r['team'] ? ' / ' . $r['team'] : '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" style="text-align:center; color:#8a97a8; padding:26px">
                        当前没有符合条件的在制品。可能刚开工、都已流转完成，或筛选条件太窄。
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div style="font-size:12px; color:#8593a8; margin-top:10px; line-height:1.8">
            口径：工序前在制 = 上道已完成 − 本道已完成；首道按工单计划数（仅已开工工单计入）。<br>
            滞留从上游最后报工起算；{{ $warnHours }} 小时黄色提醒，{{ $overdueHours }} 小时红色超期。周转天数用近 7 日合格产出做分母。
        </div>
    </div>
@endsection
