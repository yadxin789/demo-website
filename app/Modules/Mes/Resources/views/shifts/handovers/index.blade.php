@extends('mes::layouts.app')

@section('title', '交接班')
@section('sub', '接班交接记录 · 遗留事项闭环 · 班长确认')

@push('styles')
    <style>
        .ho-row.pending { background: #fffdf6; }
        .ho-row.confirmed td { background: #f7fcf9; }
        .ho-item-count { font-size: 12px; }
        .ho-item-count b { font-size: 14px; }
    </style>
@endpush

@section('content')
    @include('mes::partials.org-scope-banner')

    <div class="mes-kpis">
        <div class="mes-kpi">
            <div class="lbl">本周交接单</div>
            <div class="num">{{ $stat['handovers'] }}<small>张</small></div>
            <div class="hint">{{ $weekStart->format('m-d') }} ～ {{ $weekEnd->format('m-d') }}</div>
        </div>
        <div class="mes-kpi {{ $stat['pending'] > 0 ? 'orange' : 'ok' }}">
            <div class="lbl">待确认</div>
            <div class="num">{{ $stat['pending'] }}</div>
            <div class="hint">接班班长尚未确认</div>
        </div>
        <div class="mes-kpi {{ $stat['open_items'] > 0 ? 'orange' : 'ok' }}">
            <div class="lbl">未闭环事项</div>
            <div class="num">{{ $stat['open_items'] }}</div>
            <div class="hint">跨班遗留待处理</div>
        </div>
        <div class="mes-kpi {{ $stat['critical_items'] > 0 ? 'bad' : 'ok' }}">
            <div class="lbl">严重未闭环</div>
            <div class="num">{{ $stat['critical_items'] }}</div>
            <div class="hint">需当班优先处理</div>
        </div>
    </div>

    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:12px">
            <div style="font-weight:600">交接班记录 <span style="color:#8593a8; font-weight:400; font-size:12px">（{{ $handovers->count() }} 张）</span></div>
            <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap">
                <form method="get" style="display:flex; gap:6px">
                    <input type="date" name="date" value="{{ $weekStart->toDateString() }}" class="form-control form-control-sm" style="width:150px">
                    <select name="status" class="form-select form-select-sm" style="width:120px">
                        <option value="" @selected($status === '')>全部状态</option>
                        <option value="pending" @selected($status === 'pending')>待确认</option>
                        <option value="confirmed" @selected($status === 'confirmed')>已确认</option>
                    </select>
                    <button class="btn btn-sm btn-outline-secondary">筛选</button>
                </form>
                <a class="btn btn-sm btn-outline-primary" href="{{ route('mes.shifts.schedule.index', ['date' => $weekStart->toDateString()]) }}">去排班表发起交接</a>
            </div>
        </div>

        <div style="overflow:auto">
            <table class="mes-table" style="font-size:12px; min-width:980px">
                <thead>
                <tr>
                    <th>接班排班</th>
                    <th>上一班</th>
                    <th>交班 / 接班</th>
                    <th>交接时间</th>
                    <th>事项</th>
                    <th>状态</th>
                    <th style="width:150px"></th>
                </tr>
                </thead>
                <tbody>
                @forelse ($handovers as $h)
                    <tr class="ho-row {{ $h->status }}">
                        <td>
                            <a href="{{ route('mes.shifts.handovers.show', $h) }}" style="font-weight:600">
                                {{ $h->schedule?->schedule_date?->format('m-d') }} · {{ $h->schedule?->shift?->name }}
                            </a>
                            <div style="color:#8593a8; font-size:11px">{{ $h->schedule?->line?->name }} · {{ $h->schedule?->line?->code }}</div>
                        </td>
                        <td>
                            {{ $h->outgoing?->shift?->name ?? '无' }}
                            <div style="color:#8593a8; font-size:11px">{{ $h->outgoing?->schedule_date?->format('m-d') ?? '' }}</div>
                        </td>
                        <td>
                            {{ $h->fromLeader?->name ?? '—' }}
                            <span style="color:#b8c5d4">→</span>
                            {{ $h->toLeader?->name ?? '—' }}
                        </td>
                        <td>{{ $h->handover_at?->format('m-d H:i') }}</td>
                        <td class="ho-item-count">
                            <b style="color:{{ $h->open_items > 0 ? '#c98100' : '#1d9d61' }}">{{ $h->open_items }}</b>
                            <span style="color:#8593a8">/ {{ $h->items->count() }} 未闭环</span>
                            @if ($h->critical_items > 0)
                                <div style="color:#d33; font-size:11px">严重 {{ $h->critical_items }} 项</div>
                            @endif
                        </td>
                        <td>
                            <span class="mes-badge {{ $h->status === 'confirmed' ? 'b-done' : 'b-draft' }}">
                                {{ $h->status === 'confirmed' ? '已确认' : '待确认' }}
                            </span>
                            @if ($h->confirmer)
                                <div style="color:#8593a8; font-size:10px">{{ $h->confirmer->name }} {{ $h->confirmed_at?->format('m-d H:i') }}</div>
                            @endif
                        </td>
                        <td style="white-space:nowrap">
                            <a class="btn btn-sm btn-outline-secondary py-0 px-2" href="{{ route('mes.shifts.handovers.show', $h) }}">查看</a>
                            @if ($h->status === 'pending' && $canConfirm)
                                <form method="post" action="{{ route('mes.shifts.handovers.confirm', $h) }}" style="display:inline">
                                    @csrf
                                    <button class="btn btn-sm btn-primary py-0 px-2">确认</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" style="text-align:center; color:#8593a8; padding:28px">本周暂无交接班记录。到排班表点击「发起交接」创建。</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div style="font-size:12px; color:#8593a8; margin-top:8px">
            交接单挂在接班排班上；上一班系统按同产线最近班次自动匹配。事项闭环后才能作为下一班次的交接依据。
        </div>
    </div>
@endsection
