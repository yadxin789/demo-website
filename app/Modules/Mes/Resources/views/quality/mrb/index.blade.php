@extends('mes::layouts.app')

@section('title', 'MRB 评审')
@section('sub', '隔离品处置的集体决策记录：返工 / 让步接收 / 报废 / 放行')

@section('content')
    <div class="mes-kpis">
        <div class="mes-kpi {{ $stat['draft'] > 0 ? 'bad' : '' }}">
            <div class="lbl">待评审</div>
            <div class="num">{{ $stat['draft'] }}</div>
            <div class="hint">还没落结论</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">已结论</div>
            <div class="num">{{ $stat['concluded'] }}</div>
            <div class="hint">历史评审</div>
        </div>
        <div class="mes-kpi orange">
            <div class="lbl">返工</div>
            <div class="num">{{ $stat['rework'] }}</div>
            <div class="hint">已建返工工单</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">报废 / 让步</div>
            <div class="num">{{ $stat['scrap'] }} / {{ $stat['concession'] }}</div>
            <div class="hint">处置分布</div>
        </div>
    </div>

    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:14px">
            <form method="get" style="display:flex; gap:8px; align-items:center">
                <select name="status" class="form-select form-select-sm" style="width:140px">
                    <option value="">全部状态</option>
                    <option value="draft" @selected($status === 'draft')>待评审</option>
                    <option value="concluded" @selected($status === 'concluded')>已结论</option>
                </select>
                <button class="btn btn-sm btn-outline-secondary">查询</button>
                @if ($status !== '')
                    <a href="{{ route('mes.quality.mrb.index') }}" class="btn btn-sm btn-link">重置</a>
                @endif
            </form>
            <a href="{{ route('mes.quality.quarantines.index') }}" class="btn btn-sm btn-outline-secondary">去隔离区开评审</a>
        </div>

        <table class="mes-table" style="font-size:13px">
            <thead>
            <tr>
                <th>评审单</th>
                <th>隔离单 / 批次</th>
                <th>工单 / 产品</th>
                <th class="num">数量</th>
                <th>主持人</th>
                <th>会议时间</th>
                <th>结论</th>
                <th>状态</th>
                <th>操作</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($reviews as $r)
                <tr>
                    <td style="font-family:ui-monospace,Consolas,monospace">{{ $r->review_no }}</td>
                    <td>
                        @if ($r->quarantine)
                            <a href="{{ route('mes.quality.quarantines.show', $r->quarantine) }}" style="color:#16233f; font-family:ui-monospace,Consolas,monospace">
                                {{ $r->quarantine->quarantine_no }}
                            </a>
                            @if ($r->quarantine->lot_no)
                                <div style="font-size:12px; color:#8a97a8">{{ $r->quarantine->lot_no }}</div>
                            @endif
                        @else — @endif
                    </td>
                    <td>
                        @if ($r->quarantine?->workOrder)
                            <a href="{{ route('mes.work-orders.show', $r->quarantine->work_order_id) }}" style="color:#16233f">{{ $r->quarantine->workOrder->order_no }}</a>
                        @else <span style="color:#a8b3c1">—</span> @endif
                    </td>
                    <td class="num">{{ rtrim(rtrim(number_format((float) ($r->quarantine?->qty ?? 0), 3), '0'), '.') }}</td>
                    <td>{{ $r->chair?->name ?? '—' }}</td>
                    <td style="font-size:12px; color:#6b7a90">{{ $r->meeting_at?->format('m-d H:i') ?? '—' }}</td>
                    <td>
                        @if ($r->conclusion)
                            <span class="mes-badge {{ $r->conclusion === 'scrap' ? 'b-bad' : ($r->conclusion === 'rework' ? 'b-progress' : 'b-released') }}">
                                {{ $conclusions[$r->conclusion] ?? $r->conclusion }}
                            </span>
                        @else <span style="color:#a8b3c1">待定</span> @endif
                    </td>
                    <td>
                        <span class="mes-badge {{ $r->status === 'concluded' ? 'b-done' : 'b-draft' }}">
                            {{ $r->status === 'concluded' ? '已结论' : '待评审' }}
                        </span>
                    </td>
                    <td>
                        @if ($r->status !== 'concluded' && $r->quarantine)
                            <a href="{{ route('mes.quality.quarantines.show', $r->quarantine) }}" class="btn btn-sm btn-outline-primary">去落结论</a>
                        @else
                            <span style="font-size:12px; color:#8a97a8">{{ $r->decider?->name }} {{ $r->decided_at?->format('m-d') }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="9"><div class="mes-empty">还没有 MRB 评审。到隔离单详情里「开 MRB 评审」。</div></td></tr>
            @endforelse
            </tbody>
        </table>

        <div style="margin-top:14px">{{ $reviews->links() }}</div>
    </div>
@endsection
