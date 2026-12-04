@extends('mes::layouts.app')

@section('title', '召回演练 · ' . $drill->drill_no)
@section('sub', $drill->lot_no . ' · 影响范围快照与关闭归档')

@push('styles')
    <style>
        .rd-kpi { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
        .rd-kpi .box { background: #fff; border: 1px solid #e8eef7; border-radius: 10px; padding: 10px 12px; }
        .rd-kpi .lbl { font-size: 11px; color: #7b8899; }
        .rd-kpi .num { font-size: 20px; font-weight: 700; color: #16233f; font-variant-numeric: tabular-nums; }
        .rd-kpi .num small { font-size: 11px; font-weight: 500; color: #8a97a8; margin-left: 2px; }
        .rd-head { display: flex; gap: 16px; align-items: flex-start; flex-wrap: wrap; }
        .rd-title { font-size: 20px; font-weight: 700; color: #16233f; margin: 2px 0 6px; }
        .rd-meta { display: flex; gap: 18px; flex-wrap: wrap; font-size: 12px; color: #52637a; }
        .rd-meta b { color: #16233f; }
        .rd-badge { display: inline-block; padding: 2px 9px; border-radius: 999px; font-size: 11px; line-height: 1.8; }
        .rd-badge.issued { background: #fff4e0; color: #a85700; }
        .rd-badge.closed { background: #e6f6ea; color: #237032; }
        .rd-badge.supplier { background: #eef2ff; color: #3a4bb0; }
        .rd-badge.process { background: #fff1e8; color: #a8521b; }
        .rd-badge.customer { background: #ffe9ef; color: #b0254d; }
        .rd-badge.other { background: #eceff4; color: #5b6a7f; }
        .rd-sec { font-weight: 600; font-size: 14px; margin: 2px 0 8px; color: #16233f; }
        .rd-code { font-family: ui-monospace, Consolas, monospace; font-size: 12px; color: #1c5fa8; }
        .rd-hint { font-size: 11px; color: #8a97a8; }
        .rd-tbl-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
        .rd-tbl-wrap .mes-table { min-width: 820px; }
        .rd-reason { background: #fff8f0; border: 1px solid #f6e2c8; border-radius: 8px; padding: 10px 12px; font-size: 13px; color: #6b4a1c; }
        .rd-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 12px; }
        .rd-grid > * { min-width: 0; }
        .rd-closeform { display: grid; grid-template-columns: 1fr auto; gap: 8px; align-items: end; }
        .rd-closeform > * { min-width: 0; }
        @media (max-width: 700px) { .rd-closeform { grid-template-columns: 1fr; } }
        @media (max-width: 900px) { .rd-grid { grid-template-columns: 1fr; } }
        @media (max-width: 1100px) { .rd-kpi { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 640px) { .rd-tbl-wrap .mes-table { min-width: 680px; } .rd-hide-sm { display: none; } }
    </style>
@endpush

@section('content')
    @php
        $totals = $snapshot['totals'] ?? ['lots' => 0, 'work_orders' => 0, 'receipts' => 0, 'qty' => 0, 'quarantined_qty' => 0, 'quarantines' => 0, 'ng_inspections' => 0, 'depth' => 0];
        $lots = $snapshot['lots'] ?? [];
        $orders = $snapshot['work_orders'] ?? [];
        $receipts = $snapshot['receipts'] ?? [];
        $quarantines = $snapshot['quarantines'] ?? [];
        $ngs = $snapshot['ng_inspections'] ?? [];
        $root = $snapshot['root'] ?? [];
    @endphp

    <div class="mes-card">
        <div class="rd-head">
            <div style="flex:1;min-width:260px">
                <div class="rd-code">{{ $drill->drill_no }}</div>
                <div class="rd-title">{{ $root['material_name'] ?? $drill->lot_no }}</div>
                <div class="rd-meta">
                    <span>可疑批次：<b class="rd-code">{{ $drill->lot_no }}</b></span>
                    <span>触发：<span class="rd-badge {{ $drill->trigger_type }}">{{ $drill->triggerLabel() }}</span></span>
                    <span>状态：<span class="rd-badge {{ $drill->status }}">{{ $drill->statusLabel() }}</span></span>
                    <span>发起：<b>{{ $drill->issued_by }}</b> {{ $drill->issued_at?->format('Y-m-d H:i') }}</span>
                    @if ($drill->closed_at)
                        <span>关闭：<b>{{ $drill->closed_by }}</b> {{ $drill->closed_at->format('Y-m-d H:i') }}</span>
                    @endif
                </div>
            </div>
            <a class="btn btn-sm btn-light" href="{{ route('mes.recalls.index') }}">返回召回演练</a>
        </div>

        <div class="rd-reason" style="margin-top:12px">
            <b>触发原因：</b>{{ $drill->reason }}
            @if ($drill->close_note)
                <div style="margin-top:6px"><b>关闭说明：</b>{{ $drill->close_note }}</div>
            @endif
        </div>

        <div class="rd-kpi" style="margin-top:12px">
            <div class="box">
                <div class="lbl">受影响批次</div>
                <div class="num">{{ $drill->affected_lots }}<small>批</small></div>
                <div class="rd-hint">追溯深度 {{ $drill->depth }} 层</div>
            </div>
            <div class="box">
                <div class="lbl">受影响工单</div>
                <div class="num">{{ $drill->affected_work_orders }}<small>张</small></div>
                <div class="rd-hint">含半成品与成品工单</div>
            </div>
            <div class="box">
                <div class="lbl">完工入库单</div>
                <div class="num">{{ $drill->affected_receipts }}<small>单</small></div>
                <div class="rd-hint">已隔离 {{ $totals['quarantines'] ?? 0 }} 单 / {{ number_format((float) ($totals['quarantined_qty'] ?? 0), 0) }} 件</div>
            </div>
            <div class="box">
                <div class="lbl">在库影响数量</div>
                <div class="num">{{ number_format((float) $drill->affected_qty, 0) }}<small>件</small></div>
                <div class="rd-hint">NG 检验 {{ $totals['ng_inspections'] ?? 0 }} 条</div>
            </div>
        </div>
    </div>

    <div class="mes-card" style="margin-top:12px">
        <div class="rd-sec">批次谱系（{{ count($lots) }}）</div>
        <div class="rd-tbl-wrap">
            <table class="table table-sm mes-table align-middle mb-0">
                <thead><tr><th>层级</th><th>批次号</th><th>物料</th><th>来源</th><th>工单</th><th>数量</th><th class="rd-hide-sm">上级批次</th><th class="rd-hide-sm">日期</th></tr></thead>
                <tbody>
                @forelse ($lots as $row)
                    <tr>
                        <td>{{ $row['depth'] }}</td>
                        <td class="rd-code">{{ $row['lot_no'] }}</td>
                        <td>{{ $row['material_name'] }} <span class="rd-hint">{{ $row['material_code'] }}</span></td>
                        <td>{{ $row['source'] === 'purchase' ? '采购' : '生产' }}</td>
                        <td>{{ $row['work_order_no'] ?? '—' }}</td>
                        <td>{{ number_format((float) $row['qty'], 0) }} {{ $row['unit'] }}</td>
                        <td class="rd-hide-sm rd-code">{{ $row['parent_lot_no'] ?? '—' }}</td>
                        <td class="rd-hide-sm">{{ $row['produced_at'] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="rd-hint" style="text-align:center;padding:16px">快照中没有批次</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="rd-grid">
        <div class="mes-card">
            <div class="rd-sec">受影响工单（{{ count($orders) }}）</div>
            <div class="rd-tbl-wrap">
                <table class="table table-sm mes-table align-middle mb-0" style="min-width:520px">
                    <thead><tr><th>工单</th><th>产品</th><th>状态</th><th>计划 / 完成</th></tr></thead>
                    <tbody>
                    @forelse ($orders as $row)
                        <tr>
                            <td class="rd-code">{{ $row['order_no'] }}</td>
                            <td>{{ $row['product_name'] }}</td>
                            <td>{{ $row['status'] }}</td>
                            <td>{{ number_format((float) $row['plan_qty'], 0) }} / {{ number_format((float) $row['done_qty'], 0) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="rd-hint" style="text-align:center;padding:14px">没有关联工单</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mes-card">
            <div class="rd-sec">完工入库 / 在库（{{ count($receipts) }}）</div>
            <div class="rd-tbl-wrap">
                <table class="table table-sm mes-table align-middle mb-0" style="min-width:520px">
                    <thead><tr><th>入库单</th><th>批次</th><th>仓库</th><th>数量</th><th class="rd-hide-sm">入库时间</th></tr></thead>
                    <tbody>
                    @forelse ($receipts as $row)
                        <tr>
                            <td class="rd-code">{{ $row['receipt_no'] }}</td>
                            <td class="rd-code">{{ $row['lot_no'] }}</td>
                            <td>{{ $row['warehouse'] }}</td>
                            <td>{{ number_format((float) $row['qty'], 0) }} {{ $row['unit'] }}</td>
                            <td class="rd-hide-sm">{{ $row['received_at'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="rd-hint" style="text-align:center;padding:14px">没有入库记录</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="rd-grid">
        <div class="mes-card">
            <div class="rd-sec">隔离单（{{ count($quarantines) }}）</div>
            <div class="rd-tbl-wrap">
                <table class="table table-sm mes-table align-middle mb-0" style="min-width:520px">
                    <thead><tr><th>隔离单</th><th>批次</th><th>数量</th><th>状态</th><th class="rd-hide-sm">位置</th></tr></thead>
                    <tbody>
                    @forelse ($quarantines as $row)
                        <tr>
                            <td class="rd-code">{{ $row['quarantine_no'] }}</td>
                            <td class="rd-code">{{ $row['lot_no'] }}</td>
                            <td>{{ number_format((float) $row['qty'], 0) }} {{ $row['unit'] }}</td>
                            <td>{{ $row['status_label'] }}</td>
                            <td class="rd-hide-sm">{{ $row['location'] ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="rd-hint" style="text-align:center;padding:14px">该范围暂无隔离单</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mes-card">
            <div class="rd-sec">NG 检验（{{ count($ngs) }}）</div>
            <div class="rd-tbl-wrap">
                <table class="table table-sm mes-table align-middle mb-0" style="min-width:520px">
                    <thead><tr><th>检验单</th><th>工单 ID</th><th>类型</th><th>判定时间</th></tr></thead>
                    <tbody>
                    @forelse ($ngs as $row)
                        <tr>
                            <td class="rd-code">{{ $row['inspection_no'] }}</td>
                            <td>{{ $row['work_order_id'] }}</td>
                            <td>{{ $row['type'] }}</td>
                            <td>{{ $row['inspected_at'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="rd-hint" style="text-align:center;padding:14px">该范围暂无 NG 检验</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="mes-card" style="margin-top:12px">
        @if ($drill->isClosed())
            <div class="rd-hint"><i class="fa-solid fa-circle-check" style="color:#237032"></i> 该演练已关闭，快照与关闭说明只读保存。</div>
        @elseif ($canManage)
            <form method="post" action="{{ route('mes.recalls.close', $drill) }}" class="rd-closeform">
                @csrf
                <div>
                    <label class="form-label">关闭说明（处置结果、库存冻结/挑选/报废数量）</label>
                    <input name="close_note" class="form-control form-control-sm" maxlength="300" placeholder="例如：成品库 1,250 件已冻结，客户在途 0，待 MRB 评审后报废" required>
                </div>
                <button class="btn btn-sm btn-primary">关闭演练并归档</button>
            </form>
        @else
            <div class="rd-hint">当前岗位可查看清单，关闭演练由计划员 / 管理员执行。</div>
        @endif
        <div class="rd-hint" style="margin-top:8px">清单为发起时点快照：批次、工单、入库、隔离与 NG 检验均按当时数据固化，后续变化不影响本单。</div>
    </div>
@endsection
