@extends('mes::layouts.app')

@section('title', '交接班详情')
@section('sub', '接班确认与遗留事项闭环')

@push('styles')
    <style>
        .ho-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap; }
        .ho-meta { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; margin-top: 14px; }
        .ho-meta .box { background: #f7fbff; border: 1px solid #e2ecf5; border-radius: 10px; padding: 10px 12px; }
        .ho-meta .lbl { color: #8593a8; font-size: 11px; }
        .ho-meta .val { font-weight: 600; margin-top: 3px; font-size: 14px; }
        .ho-text { white-space: pre-wrap; line-height: 1.7; }
        .sev-critical { color: #d33; font-weight: 600; }
        .sev-watch { color: #c98100; }
        .item-closed td { opacity: .62; text-decoration: line-through; }
    </style>
@endpush

@section('content')
    <div class="mes-card">
        <div class="ho-head">
            <div>
                <div style="font-size:18px; font-weight:700">
                    {{ $handover->schedule->schedule_date?->format('Y-m-d') }} · {{ $handover->schedule->shift?->name }} 交接班
                </div>
                <div style="color:#6b7a90; margin-top:4px">
                    {{ $handover->schedule->line?->code }} · {{ $handover->schedule->line?->name }}
                    · {{ $handover->schedule->line?->workshop?->name }}
                </div>
            </div>
            <div style="display:flex; gap:8px; align-items:center">
                <span class="mes-badge {{ $handover->status === 'confirmed' ? 'b-done' : 'b-draft' }}">
                    {{ $handover->status === 'confirmed' ? '已确认' : '待确认' }}
                </span>
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.shifts.handovers.index', ['date' => $handover->schedule->schedule_date?->toDateString()]) }}">返回列表</a>
            </div>
        </div>

        <div class="ho-meta">
            <div class="box">
                <div class="lbl">上一班</div>
                <div class="val">{{ $handover->outgoing?->shift?->name ?? '无' }}</div>
                <div style="font-size:11px; color:#8593a8">{{ $handover->outgoing?->schedule_date?->format('m-d') ?? '—' }}</div>
            </div>
            <div class="box">
                <div class="lbl">交班 / 接班</div>
                <div class="val">{{ $handover->fromLeader?->name ?? '—' }} → {{ $handover->toLeader?->name ?? '—' }}</div>
            </div>
            <div class="box">
                <div class="lbl">交接时间</div>
                <div class="val">{{ $handover->handover_at?->format('m-d H:i') }}</div>
            </div>
            <div class="box">
                <div class="lbl">事项</div>
                <div class="val">{{ $itemStat['open'] }} 未闭环 / {{ $itemStat['total'] }} 项</div>
                <div style="font-size:11px; color:{{ $itemStat['critical'] > 0 ? '#d33' : '#8593a8' }}">严重 {{ $itemStat['critical'] }} 项</div>
            </div>
        </div>

        @if ($handover->status === 'confirmed')
            <div class="alert alert-success py-2 mt-3" style="font-size:13px">
                {{ $handover->confirmer?->name ?? '系统' }} 已于 {{ $handover->confirmed_at?->format('Y-m-d H:i') }} 确认接班。
            </div>
        @elseif ($canConfirm)
            <form method="post" action="{{ route('mes.shifts.handovers.confirm', $handover) }}" class="mt-3" style="display:flex; justify-content:flex-end">
                @csrf
                <button class="btn btn-primary">确认接班</button>
            </form>
        @endif
    </div>

    <div class="mes-card">
        <div style="font-weight:600; margin-bottom:8px">交接摘要</div>
        <div class="ho-text">{{ $handover->summary ?: '未填写' }}</div>

        @if ($handover->issues)
            <hr style="margin:16px 0">
            <div style="font-weight:600; margin-bottom:8px">遗留问题</div>
            <div class="ho-text">{{ $handover->issues }}</div>
        @endif

        @if ($handover->safety_note)
            <hr style="margin:16px 0">
            <div style="font-weight:600; margin-bottom:8px">安全提示</div>
            <div class="ho-text" style="color:#b35c00">{{ $handover->safety_note }}</div>
        @endif
    </div>

    <div class="mes-card">
        <div style="font-weight:600; margin-bottom:10px">交接事项</div>
        <div style="overflow:auto">
            <table class="mes-table" style="font-size:12px; min-width:820px">
                <thead>
                <tr>
                    <th style="width:90px">类别</th>
                    <th style="width:220px">事项</th>
                    <th>说明</th>
                    <th style="width:80px">严重</th>
                    <th style="width:100px">责任人</th>
                    <th style="width:80px">状态</th>
                    <th style="width:90px"></th>
                </tr>
                </thead>
                <tbody>
                @forelse ($handover->items as $item)
                    <tr class="item-row {{ $item->status === 'closed' ? 'item-closed' : '' }}">
                        <td><span class="mes-badge b-draft">{{ $categories[$item->category] ?? $item->category }}</span></td>
                        <td style="font-weight:600">{{ $item->title }}</td>
                        <td>{{ $item->detail ?: '—' }}</td>
                        <td class="{{ $item->severity === 'critical' ? 'sev-critical' : ($item->severity === 'watch' ? 'sev-watch' : '') }}">{{ $severities[$item->severity] ?? $item->severity }}</td>
                        <td>{{ $item->owner ?: '—' }}</td>
                        <td>{{ $item->status === 'closed' ? '已闭环' : '待处理' }}</td>
                        <td>
                            @if ($canManage)
                                <form method="post" action="{{ route('mes.shifts.handovers.items.toggle', [$handover, $item]) }}">
                                    @csrf
                                    <button class="btn btn-sm py-0 px-2 {{ $item->status === 'closed' ? 'btn-outline-secondary' : 'btn-outline-primary' }}">
                                        {{ $item->status === 'closed' ? '重开' : '闭环' }}
                                    </button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" style="text-align:center; color:#8593a8; padding:20px">暂无交接事项，可在下方补录。</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if ($handover->status !== 'confirmed' && $canManage)
            <hr style="margin:16px 0">
            <div style="font-weight:600; margin-bottom:8px">补录事项</div>
            @if ($errors->any())
                <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
            @endif
            <form method="post" action="{{ route('mes.shifts.handovers.items.store', $handover) }}">
                @csrf
                <div class="row g-2 align-items-end">
                    <div class="col-md-2">
                        <label class="form-label" style="font-size:12px">类别</label>
                        <select name="category" class="form-select form-select-sm">
                            @foreach ($categories as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" style="font-size:12px">事项</label>
                        <input name="title" class="form-control form-control-sm" maxlength="128" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" style="font-size:12px">说明</label>
                        <input name="detail" class="form-control form-control-sm" maxlength="500">
                    </div>
                    <div class="col-md-1">
                        <label class="form-label" style="font-size:12px">严重</label>
                        <select name="severity" class="form-select form-select-sm">
                            @foreach ($severities as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" style="font-size:12px">责任人</label>
                        <input name="owner" class="form-control form-control-sm" maxlength="64">
                    </div>
                    <div class="col-md-1">
                        <button class="btn btn-sm btn-primary w-100">添加</button>
                    </div>
                </div>
            </form>
        @endif
    </div>
@endsection
