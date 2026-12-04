@extends('mes::layouts.app')

@section('title', '召回演练')
@section('sub', '按可疑批次反查受影响工单与库存，形成可归档的召回清单')

@push('styles')
    <style>
        .rc-kpi { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
        .rc-kpi .box { background: #fff; border: 1px solid #e8eef7; border-radius: 10px; padding: 10px 12px; }
        .rc-kpi .lbl { font-size: 11px; color: #7b8899; }
        .rc-kpi .num { font-size: 20px; font-weight: 700; color: #16233f; font-variant-numeric: tabular-nums; }
        .rc-kpi .num small { font-size: 11px; font-weight: 500; color: #8a97a8; margin-left: 2px; }
        .rc-kpi .box.warn .num { color: #a85700; }
        .rc-sec { font-weight: 600; font-size: 14px; margin: 4px 0 10px; color: #16233f; }
        .rc-mini { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 8px; }
        .rc-mini .m { background: #f8fafd; border: 1px solid #eef2f8; border-radius: 8px; padding: 8px 10px; }
        .rc-mini .m .k { font-size: 11px; color: #7b8899; }
        .rc-mini .m .v { font-size: 15px; font-weight: 700; color: #16233f; font-variant-numeric: tabular-nums; }
        .rc-root { display: flex; gap: 18px; flex-wrap: wrap; align-items: center; background: #f6f9ff; border: 1px solid #dce8fb; border-radius: 10px; padding: 10px 12px; }
        .rc-root b { color: #16233f; }
        .rc-code { font-family: ui-monospace, Consolas, monospace; font-size: 12px; color: #1c5fa8; }
        .rc-tbl-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
        .rc-tbl-wrap .mes-table { min-width: 780px; }
        .rc-badge { display: inline-block; padding: 2px 9px; border-radius: 999px; font-size: 11px; line-height: 1.8; }
        .rc-badge.issued { background: #fff4e0; color: #a85700; }
        .rc-badge.closed { background: #e6f6ea; color: #237032; }
        .rc-badge.supplier { background: #eef2ff; color: #3a4bb0; }
        .rc-badge.process { background: #fff1e8; color: #a8521b; }
        .rc-badge.customer { background: #ffe9ef; color: #b0254d; }
        .rc-badge.other { background: #eceff4; color: #5b6a7f; }
        .rc-hint { font-size: 11px; color: #8a97a8; }
        .rc-warn { background: #fff8e6; border: 1px solid #f3e0a8; color: #8a6100; border-radius: 8px; padding: 8px 10px; font-size: 12px; }
        .rc-form { display: grid; grid-template-columns: 180px 1fr auto; gap: 8px; align-items: end; }
        .rc-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-top: 14px; }
        .rc-grid > * { min-width: 0; }
        @media (max-width: 1100px) { .rc-kpi { grid-template-columns: repeat(2, minmax(0, 1fr)); } .rc-mini { grid-template-columns: repeat(2, minmax(0, 1fr)); } .rc-form { grid-template-columns: 1fr; } }
        @media (max-width: 900px) { .rc-grid { grid-template-columns: 1fr; } }
        @media (max-width: 640px) { .rc-tbl-wrap .mes-table { min-width: 640px; } .rc-hide-sm { display: none; } }
    </style>
@endpush

@section('content')
    @php
        $totals = $preview['totals'] ?? null;
    @endphp

    <div class="rc-kpi">
        <div class="box">
            <div class="lbl">演练总数</div>
            <div class="num">{{ $summary['total'] }}<small>次</small></div>
            <div class="rc-hint">覆盖 {{ $summary['lot_count'] }} 个可疑批次</div>
        </div>
        <div class="box warn">
            <div class="lbl">进行中</div>
            <div class="num">{{ $summary['open'] }}<small>次</small></div>
            <div class="rc-hint">需跟进处置与关闭</div>
        </div>
        <div class="box">
            <div class="lbl">已关闭</div>
            <div class="num">{{ $summary['closed'] }}<small>次</small></div>
            <div class="rc-hint">已归档，可复查快照</div>
        </div>
        <div class="box">
            <div class="lbl">累计影响入库数量</div>
            <div class="num">{{ number_format((float) $summary['affected_qty'], 0) }}<small>件</small></div>
            <div class="rc-hint">按演练发起时的入库快照汇总</div>
        </div>
    </div>

    <div class="mes-card" style="margin-top:12px">
        <div class="rc-sec">① 选可疑批次，先看影响范围</div>
        <form method="get" action="{{ route('mes.recalls.index') }}" class="rc-form">
            <div>
                <label class="form-label">可疑批次号</label>
                <input name="lot" class="form-control form-control-sm" value="{{ $lotNo }}" placeholder="如 LOT-P202612-101" maxlength="64">
            </div>
            <div class="rc-hint">支持采购批次、半成品批次、成品批次；系统会沿批次父子关系逐层向下展开，最多 8 层。</div>
            <button class="btn btn-sm btn-primary"><i class="fa-solid fa-magnifying-glass"></i> 追溯预览</button>
        </form>

        @if ($preview)
            <div style="border-top:1px dashed #eef1f6;margin:12px 0;padding-top:12px">
                @if (! $preview['found'])
                    <div class="alert alert-danger py-2 mb-0">未找到批次 <b>{{ $preview['lot_no'] }}</b>，请到「批次追溯」确认批次号后再试。</div>
                @else
                    <div class="rc-root">
                        <span class="rc-code">{{ $preview['root']['lot_no'] }}</span>
                        <span><b>{{ $preview['root']['material_name'] ?? '—' }}</b> <span class="rc-hint">{{ $preview['root']['material_code'] }}</span></span>
                        <span>来源：<b>{{ $preview['root']['source'] === 'purchase' ? '采购入库' : '生产批次' }}</b></span>
                        <span>数量：<b>{{ number_format((float) $preview['root']['qty'], 0) }}</b> {{ $preview['root']['unit'] }}</span>
                        @if ($preview['root']['work_order_no'])
                            <span>工单：<b>{{ $preview['root']['work_order_no'] }}</b></span>
                        @endif
                        <span>生产/入库日期：<b>{{ $preview['root']['produced_at'] ?? '—' }}</b></span>
                    </div>

                    <div class="rc-mini" style="margin-top:10px">
                        <div class="m"><div class="k">受影响批次</div><div class="v">{{ $totals['lots'] }}</div></div>
                        <div class="m"><div class="k">受影响工单</div><div class="v">{{ $totals['work_orders'] }}</div></div>
                        <div class="m"><div class="k">完工入库单</div><div class="v">{{ $totals['receipts'] }}</div></div>
                        <div class="m"><div class="k">在库数量</div><div class="v">{{ number_format((float) $totals['qty'], 0) }}</div></div>
                        <div class="m"><div class="k">追溯深度</div><div class="v">{{ $totals['depth'] }} 层</div></div>
                    </div>

                    @if (! empty($preview['warnings']))
                        <div class="rc-warn" style="margin-top:10px">
                            @foreach ($preview['warnings'] as $w)
                                <div>{{ $w }}</div>
                            @endforeach
                        </div>
                    @endif

                    <div class="rc-tbl-wrap" style="margin-top:12px">
                        <table class="table table-sm mes-table align-middle mb-0">
                            <thead><tr><th>层级</th><th>批次号</th><th>物料</th><th>来源</th><th>工单</th><th>数量</th><th class="rc-hide-sm">上级批次</th><th class="rc-hide-sm">日期</th></tr></thead>
                            <tbody>
                            @foreach ($preview['lots'] as $row)
                                <tr>
                                    <td>{{ $row['depth'] }}</td>
                                    <td class="rc-code">{{ $row['lot_no'] }}</td>
                                    <td>{{ $row['material_name'] }} <span class="rc-hint">{{ $row['material_code'] }}</span></td>
                                    <td>{{ $row['source'] === 'purchase' ? '采购' : '生产' }}</td>
                                    <td>{{ $row['work_order_no'] ?? '—' }}</td>
                                    <td>{{ number_format((float) $row['qty'], 0) }} {{ $row['unit'] }}</td>
                                    <td class="rc-hide-sm rc-code">{{ $row['parent_lot_no'] ?? '—' }}</td>
                                    <td class="rc-hide-sm">{{ $row['produced_at'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="rc-grid">
                        <div>
                            <div class="rc-sec" style="font-size:13px">受影响工单（{{ $totals['work_orders'] }}）</div>
                            <div class="rc-tbl-wrap">
                                <table class="table table-sm mes-table align-middle mb-0" style="min-width:520px">
                                    <thead><tr><th>工单</th><th>产品</th><th>状态</th><th>计划 / 完成</th></tr></thead>
                                    <tbody>
                                    @forelse ($preview['work_orders'] as $row)
                                        <tr>
                                            <td class="rc-code">{{ $row['order_no'] }}</td>
                                            <td>{{ $row['product_name'] }}</td>
                                            <td>{{ $row['status'] }}</td>
                                            <td>{{ number_format((float) $row['plan_qty'], 0) }} / {{ number_format((float) $row['done_qty'], 0) }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="rc-hint" style="text-align:center;padding:14px">没有关联工单</td></tr>
                                    @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div>
                            <div class="rc-sec" style="font-size:13px">完工入库 / 在库（{{ $totals['receipts'] }}）</div>
                            <div class="rc-tbl-wrap">
                                <table class="table table-sm mes-table align-middle mb-0" style="min-width:520px">
                                    <thead><tr><th>入库单</th><th>批次</th><th>仓库</th><th>数量</th><th class="rc-hide-sm">入库时间</th></tr></thead>
                                    <tbody>
                                    @forelse ($preview['receipts'] as $row)
                                        <tr>
                                            <td class="rc-code">{{ $row['receipt_no'] }}</td>
                                            <td class="rc-code">{{ $row['lot_no'] }}</td>
                                            <td>{{ $row['warehouse'] }}</td>
                                            <td>{{ number_format((float) $row['qty'], 0) }} {{ $row['unit'] }}</td>
                                            <td class="rc-hide-sm">{{ $row['received_at'] }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="rc-hint" style="text-align:center;padding:14px">没有完工入库记录</td></tr>
                                    @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div style="display:flex;gap:16px;justify-content:space-between;flex-wrap:wrap;margin-top:14px">
                        <div class="rc-hint">
                            已隔离：<b>{{ $totals['quarantines'] }}</b> 单 / {{ number_format((float) $totals['quarantined_qty'], 0) }} 件；
                            NG 检验：<b>{{ $totals['ng_inspections'] }}</b> 条。
                        </div>
                        <div class="rc-hint">清单只覆盖系统内入库记录，不含已出库/客户在途数量。</div>
                    </div>

                    @if ($canManage)
                        <form method="post" action="{{ route('mes.recalls.store') }}" style="border-top:1px dashed #eef1f6;margin-top:12px;padding-top:12px">
                            @csrf
                            <input type="hidden" name="lot_no" value="{{ $preview['lot_no'] }}">
                            <div class="rc-sec" style="font-size:13px">② 固化清单，发起召回演练</div>
                            <div class="rc-form">
                                <div>
                                    <label class="form-label">触发类型</label>
                                    <select name="trigger_type" class="form-select form-select-sm">
                                        @foreach ($triggers as $key => $label)
                                            <option value="{{ $key }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label">触发原因</label>
                                    <input name="reason" class="form-control form-control-sm" maxlength="300" placeholder="例如：供应商来料成分超标，需召回同批原料生产的全部成品" required>
                                </div>
                                <button class="btn btn-sm btn-danger"><i class="fa-solid fa-bullhorn"></i> 发起演练并固化清单</button>
                            </div>
                        </form>
                    @else
                        <div class="rc-hint" style="margin-top:10px">当前岗位可查看影响范围，发起与关闭演练由计划员 / 管理员执行。</div>
                    @endif
                @endif
            </div>
        @endif
    </div>

    <div class="mes-card" style="margin-top:12px">
        <div class="rc-sec">演练记录</div>
        <div class="rc-tbl-wrap">
            <table class="table table-sm mes-table align-middle mb-0">
                <thead>
                <tr>
                    <th>演练单号</th>
                    <th>可疑批次</th>
                    <th>触发类型</th>
                    <th>状态</th>
                    <th>批次</th>
                    <th>工单</th>
                    <th>入库单</th>
                    <th>影响数量</th>
                    <th class="rc-hide-sm">发起时间</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @forelse ($drills as $drill)
                    <tr>
                        <td class="rc-code">{{ $drill->drill_no }}</td>
                        <td class="rc-code">{{ $drill->lot_no }}</td>
                        <td><span class="rc-badge {{ $drill->trigger_type }}">{{ $drill->triggerLabel() }}</span></td>
                        <td><span class="rc-badge {{ $drill->status }}">{{ $drill->statusLabel() }}</span></td>
                        <td>{{ $drill->affected_lots }}</td>
                        <td>{{ $drill->affected_work_orders }}</td>
                        <td>{{ $drill->affected_receipts }}</td>
                        <td>{{ number_format((float) $drill->affected_qty, 0) }}</td>
                        <td class="rc-hide-sm">{{ $drill->issued_at?->format('Y-m-d H:i') }}</td>
                        <td><a class="btn btn-sm btn-light" href="{{ route('mes.recalls.show', $drill) }}">查看</a></td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="rc-hint" style="text-align:center;padding:18px">还没有召回演练，先在上方选择可疑批次。</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div style="margin-top:10px">{{ $drills->links() }}</div>
    </div>
@endsection
