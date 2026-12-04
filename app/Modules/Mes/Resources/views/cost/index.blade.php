@extends('mes::layouts.app')

@section('title', '工单成本')
@section('sub', '料工费归集 · 标准成本对比 · 成本构成分析')

@push('styles')
    <style>
        .ct-kpi-num { font-size: 23px; font-weight: 700; line-height: 1.45; font-variant-numeric: tabular-nums; }
        .ct-kpi-num small { font-size: 12px; font-weight: 500; color: #8a97a8; margin-left: 2px; }
        .ct-filters { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-bottom: 14px; }
        .ct-filters .spacer { margin-left: auto; }
        .ct-tbl-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
        .ct-tbl-wrap .mes-table { min-width: 1240px; }
        .ct-tbl-wrap .num { white-space: nowrap; }
        .ct-tbl-wrap .btn { white-space: nowrap; }
        .ct-order-cell { min-width: 150px; }
        .ct-order { font-family: ui-monospace, Consolas, monospace; font-size: 12px; color: #1c5fa8; }
        .ct-badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; line-height: 1.7; white-space: nowrap; }
        .ct-badge.pending { background: #eceff4; color: #5b6a7f; }
        .ct-badge.wip { background: #fff4e0; color: #a85700; }
        .ct-badge.settled { background: #e6f6ea; color: #237032; }
        .ct-badge.over { background: #ffe9ef; color: #b0254d; }
        .ct-badge.under { background: #e7f1ff; color: #1c5fa8; }
        .ct-badge.flat { background: #eceff4; color: #5b6a7f; }
        .ct-bar { display: flex; height: 14px; border-radius: 7px; overflow: hidden; background: #eef2f8; }
        .ct-bar span { display: block; height: 100%; }
        .ct-legend { display: flex; gap: 16px; flex-wrap: wrap; margin-top: 10px; font-size: 12px; color: #52637a; }
        .ct-legend i { display: inline-block; width: 9px; height: 9px; border-radius: 2px; margin-right: 5px; }
        .ct-legend b { font-variant-numeric: tabular-nums; color: #16233f; }
        .ct-split { display: grid; grid-template-columns: 1.35fr 1fr; gap: 14px; }
        .ct-rank { display: grid; gap: 9px; }
        .ct-rank-row { display: grid; grid-template-columns: 150px 1fr 96px; gap: 10px; align-items: center; font-size: 12px; }
        .ct-rank-row .bar { height: 8px; background: #edf1f7; border-radius: 5px; overflow: hidden; }
        .ct-rank-row .bar span { display: block; height: 100%; background: var(--mes-orange); border-radius: 5px; }
        .ct-rank-row .amt { text-align: right; font-variant-numeric: tabular-nums; font-weight: 600; }
        .ct-mini { font-size: 11px; color: #8a97a8; }
        .ct-rate { display: grid; grid-template-columns: 1.4fr repeat(3, 1fr) auto; gap: 8px; align-items: end; padding: 8px 0; border-bottom: 1px dashed #eef1f6; }
        .ct-rate:last-child { border-bottom: 0; }
        .ct-rate .form-label { font-size: 11px; color: #6b7a90; margin-bottom: 3px; }
        .ct-rate .name { font-size: 13px; color: #16233f; padding-bottom: 6px; }
        .ct-rate .name .code { display: block; font-family: ui-monospace, Consolas, monospace; font-size: 11px; color: #8a97a8; }
        .ct-hint { font-size: 12px; color: #7b8899; line-height: 1.8; }
        .ct-scroll-hint { display: none; }

        @media (max-width: 1100px) { .ct-split { grid-template-columns: 1fr; } }
        @media (max-width: 640px) {
            .mes-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
            .mes-kpi { padding: 10px 12px; }
            .ct-kpi-num { font-size: 19px; }
            .ct-filters .spacer { display: none; }
            .ct-rank-row { grid-template-columns: 110px 1fr 78px; }
            .ct-rate { grid-template-columns: 1fr 1fr; }
            .ct-rate .name { grid-column: 1 / -1; }
            .ct-rate .btn { width: 100%; }
            .ct-tbl-wrap .mes-table { min-width: 760px; }
            .ct-scroll-hint { display: inline; color: #a85700; }
            .ct-hide-sm { display: none; }
            .ct-order-cell { min-width: 0; }
        }
    </style>
@endpush

@section('content')
    @php
        $money = fn ($v, $d = 2) => $v === null ? '—' : number_format((float) $v, $d);
        $wan = fn ($v) => $v === null ? '—' : number_format((float) $v / 10000, 2);
        $varianceBadge = function ($rate) {
            if ($rate === null) return ['flat', '—'];
            if ($rate > 5) return ['over', '超支 '.number_format($rate, 1).'%'];
            if ($rate < -5) return ['under', '低 '.number_format(abs($rate), 1).'%'];
            return ['flat', '正常 '.number_format($rate, 1).'%'];
        };
        $compositionRows = [
            ['label' => '材料', 'value' => $summary['material_cost'], 'pct' => $summary['composition']['material'], 'color' => '#1c7ed6'],
            ['label' => '人工', 'value' => $summary['labor_cost'], 'pct' => $summary['composition']['labor'], 'color' => '#2f9e63'],
            ['label' => '机器', 'value' => $summary['machine_cost'], 'pct' => $summary['composition']['machine'], 'color' => '#f08c00'],
            ['label' => '制造费用', 'value' => $summary['overhead_cost'], 'pct' => $summary['composition']['overhead'], 'color' => '#7048e8'],
            ['label' => '其他', 'value' => $summary['other_cost'], 'pct' => $summary['composition']['other'], 'color' => '#868e96'],
        ];
        $maxCenter = collect($centers)->max('total_cost') ?: 1;
        $maxTop = collect($top)->max('total_cost') ?: 1;
    @endphp

    <div class="mes-kpis">
        <div class="mes-kpi">
            <div class="lbl">归集工单</div>
            <div class="ct-kpi-num">{{ $summary['collected_orders'] }}<small>/{{ $summary['total_orders'] }} 张</small></div>
            <div class="hint">有料工费归集的工单 · 窗口内全部</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">累计归集成本</div>
            <div class="ct-kpi-num">{{ $wan($summary['total_cost']) }}<small>万元</small></div>
            <div class="hint">材料 {{ $wan($summary['material_cost']) }} 万 · 在制 {{ $wan($summary['wip_material_cost']) }} 万 · 转换 {{ $wan($summary['labor_cost'] + $summary['machine_cost'] + $summary['overhead_cost'] + $summary['other_cost']) }} 万</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">平均单位成本</div>
            <div class="ct-kpi-num">{{ $money($summary['avg_unit_cost']) }}<small>元/件</small></div>
            <div class="hint">按已产出 {{ number_format($summary['produced_qty'], 0) }} 件加权</div>
        </div>
        <div class="mes-kpi {{ $summary['over_std_orders'] > 0 ? 'orange' : 'ok' }}">
            <div class="lbl">超标准工单</div>
            <div class="ct-kpi-num">{{ $summary['over_std_orders'] }}<small>张</small></div>
            <div class="hint">超支合计 {{ $money($summary['over_variance_total']) }} 元 · 工时报工覆盖 {{ $summary['coverage'] === null ? '—' : number_format($summary['coverage'], 1).'%' }}</div>
        </div>
    </div>

    <div class="mes-card">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:8px">
            <div>
                <div style="font-weight:600;font-size:14px">成本构成</div>
                <div class="ct-mini">全部工单合计 · 单位：元</div>
            </div>
            <div class="ct-mini">{{ $orgLabel }} · 材料按领料量×标准单价，转换成本按工时×费率卡</div>
        </div>
        <div class="ct-bar">
            @foreach ($compositionRows as $item)
                @if ($item['pct'] > 0)
                    <span style="width:{{ $item['pct'] }}%;background:{{ $item['color'] }}" title="{{ $item['label'] }} {{ $item['pct'] }}%"></span>
                @endif
            @endforeach
        </div>
        <div class="ct-legend">
            @foreach ($compositionRows as $item)
                <span><i style="background:{{ $item['color'] }}"></i>{{ $item['label'] }} <b>{{ $money($item['value']) }}</b> <span class="ct-mini">{{ $item['pct'] }}%</span></span>
            @endforeach
        </div>
    </div>

    <div class="mes-card">
        <form class="ct-filters" method="get">
            <a href="?status=&q={{ urlencode($keyword) }}"
               class="btn btn-sm {{ $status === '' ? 'btn-primary' : 'btn-outline-secondary' }}">全部</a>
            @foreach ($statusLabels as $key => $label)
                <a href="?status={{ $key }}&q={{ urlencode($keyword) }}"
                   class="btn btn-sm {{ $status === $key ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $label }}</a>
            @endforeach
            <input type="hidden" name="status" value="{{ $status }}">
            <input name="q" value="{{ $keyword }}" class="form-control form-control-sm" style="width:190px"
                   placeholder="工单号 / 产品编码 / 名称">
            <button class="btn btn-sm btn-outline-secondary">搜索</button>
            <span class="spacer"></span>
            <span class="ct-mini">{{ $rows->count() }} 张工单</span>
        </form>

        @if ($rows->isEmpty())
            <div class="mes-empty">当前筛选没有工单成本记录。</div>
        @else
            <div class="ct-tbl-wrap">
                <table class="mes-table" data-mcards="off">
                    <thead>
                    <tr>
                        <th>工单 / 产品</th>
                        <th>成本状态</th>
                        <th class="num">完成 / 计划</th>
                        <th class="num">材料</th>
                        <th class="num ct-hide-sm">人工</th>
                        <th class="num ct-hide-sm">机器</th>
                        <th class="num ct-hide-sm">制造费用</th>
                        <th class="num ct-hide-sm">其他</th>
                        <th class="num">总成本</th>
                        <th class="num">单位成本</th>
                        <th class="num ct-hide-sm">标准成本</th>
                        <th class="num">差异</th>
                        <th class="num ct-hide-sm">报工覆盖</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($rows as $row)
                        @php [$badgeClass, $badgeText] = $varianceBadge($row['variance_rate']); @endphp
                        <tr>
                            <td class="ct-order-cell">
                                <div class="ct-order">{{ $row['order_no'] }}</div>
                                <div class="ct-mini">{{ $row['product_code'] }} · {{ \Illuminate\Support\Str::limit($row['product_name'], 12) }}</div>
                            </td>
                            <td>
                                <span class="ct-badge {{ $row['cost_status'] }}">{{ $row['cost_status_label'] }}</span>
                                @if ($row['accrued_minutes'] > 0)
                                    <div class="ct-mini" style="color:#a85700">含计提</div>
                                @endif
                            </td>
                            <td class="num">{{ number_format($row['done_qty'], 0) }} / {{ number_format($row['plan_qty'], 0) }}</td>
                            <td class="num">
                                {{ $money($row['material_cost']) }}
                                @if ($row['wip_material_cost'] > 0)
                                    <div class="ct-mini" title="已领未产出部分，完工后自动结转">在制 {{ $money($row['wip_material_cost']) }}</div>
                                @endif
                            </td>
                            <td class="num ct-hide-sm">{{ $money($row['labor_cost']) }}</td>
                            <td class="num ct-hide-sm">{{ $money($row['machine_cost']) }}</td>
                            <td class="num ct-hide-sm">{{ $money($row['overhead_cost']) }}</td>
                            <td class="num ct-hide-sm">{{ $money($row['other_cost']) }}</td>
                            <td class="num" style="font-weight:600">{{ $money($row['total_cost']) }}</td>
                            <td class="num">{{ $row['unit_cost'] === null ? '—' : $money($row['unit_cost']) }}</td>
                            <td class="num ct-hide-sm">{{ $row['has_standard'] && $row['done_qty'] > 0 ? $money($row['std_total_cost']) : '—' }}</td>
                            <td class="num">
                                @if ($row['variance'] === null)
                                    <span class="ct-badge flat">—</span>
                                @else
                                    <div>{{ $money($row['variance']) }}</div>
                                    <span class="ct-badge {{ $badgeClass }}">{{ $badgeText }}</span>
                                @endif
                            </td>
                            <td class="num ct-hide-sm">{{ $row['coverage'] === null ? '—' : number_format($row['coverage'], 0).'%' }}</td>
                            <td><a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.cost.show', $row['id']) }}">明细</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="ct-hint" style="margin-top:10px">
                成本状态：待产出＝尚未产出，只有在制准备成本；在制＝已产出未完工；已完工＝已关单。
                「含计提」表示有工序未报工，已按标准工时计提人工与制造费用。
                <span class="ct-scroll-hint">窄屏可左右滑动表格查看全部列。</span>
            </div>
        @endif
    </div>

    <div class="ct-split">
        <div class="mes-card">
            <div style="font-weight:600;font-size:14px;margin-bottom:4px">按工作中心转换成本</div>
            <div class="ct-mini" style="margin-bottom:12px">人工 + 机器 + 制造费用，材料不落到工作中心</div>
            @if (empty($centers))
                <div class="mes-empty">暂无工时成本。</div>
            @else
                <div class="ct-rank">
                    @foreach ($centers as $center)
                        <div class="ct-rank-row">
                            <div>
                                <div style="font-weight:600">{{ $center['center_code'] }}</div>
                                <div class="ct-mini">{{ \Illuminate\Support\Str::limit($center['work_center'], 12) }}</div>
                            </div>
                            <div class="bar"><span style="width:{{ $maxCenter > 0 ? round($center['total_cost'] / $maxCenter * 100, 1) : 0 }}%"></span></div>
                            <div class="amt">{{ $money($center['total_cost']) }}<div class="ct-mini" style="font-weight:400">{{ number_format($center['minutes'] / 60, 1) }} 小时</div></div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="mes-card">
            <div style="font-weight:600;font-size:14px;margin-bottom:4px">产品单位成本</div>
            <div class="ct-mini" style="margin-bottom:12px">按产品汇总已产出数量加权</div>
            @if (empty($products))
                <div class="mes-empty">暂无产出。</div>
            @else
                <div class="ct-tbl-wrap">
                    <table class="mes-table" style="min-width:0">
                        <thead>
                        <tr><th>产品</th><th class="num">工单</th><th class="num">产量</th><th class="num">单位成本</th></tr>
                        </thead>
                        <tbody>
                        @foreach ($products as $product)
                            <tr>
                                <td>
                                    <div style="font-size:12px">{{ $product['product_code'] }}</div>
                                    <div class="ct-mini">{{ \Illuminate\Support\Str::limit($product['product_name'], 10) }}</div>
                                </td>
                                <td class="num">{{ $product['orders'] }}</td>
                                <td class="num">{{ number_format($product['produced_qty'], 0) }}</td>
                                <td class="num" style="font-weight:600">{{ $product['unit_cost'] === null ? '—' : $money($product['unit_cost']) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <div class="mes-card">
        <div style="font-weight:600;font-size:14px;margin-bottom:4px">成本金额 Top 6 工单</div>
        <div class="ct-mini" style="margin-bottom:12px">用于优先复盘高价值工单的料工费偏差</div>
        @if (empty($top))
            <div class="mes-empty">暂无成本数据。</div>
        @else
            <div class="ct-rank">
                @foreach ($top as $row)
                    <div class="ct-rank-row">
                        <div>
                            <div class="ct-order">{{ $row['order_no'] }}</div>
                            <div class="ct-mini">{{ $row['cost_status_label'] }}</div>
                        </div>
                        <div class="bar"><span style="width:{{ $maxTop > 0 ? round($row['total_cost'] / $maxTop * 100, 1) : 0 }}%"></span></div>
                        <div class="amt">{{ $money($row['total_cost']) }}
                            <div class="ct-mini" style="font-weight:400">单位 {{ $row['unit_cost'] === null ? '—' : $money($row['unit_cost']) }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    @if ($canManage)
        <div class="mes-card">
            <div style="font-weight:600;font-size:14px;margin-bottom:4px">工作中心费率卡</div>
            <div class="ct-mini" style="margin-bottom:10px">
                元/小时。人工、机器、制造费用分别按报工工时乘对应费率；未维护费率时按默认
                85 / 45 / 35 元/小时计算，并在工单明细标注「默认费率」。
            </div>
            @foreach ($rateCards as $card)
                <form method="post" action="{{ route('mes.cost.rates.store') }}" class="ct-rate">
                    @csrf
                    <input type="hidden" name="work_center_id" value="{{ $card['work_center']->id }}">
                    <div class="name">
                        {{ $card['work_center']->name }}
                        <span class="code">{{ $card['work_center']->code }}@if ($card['is_default']) · 默认费率 @endif</span>
                    </div>
                    <div>
                        <label class="form-label">人工费率</label>
                        <input type="number" step="0.01" min="0" name="labor_rate" class="form-control form-control-sm"
                               value="{{ number_format($card['labor_rate'], 2, '.', '') }}" required>
                    </div>
                    <div>
                        <label class="form-label">机器费率</label>
                        <input type="number" step="0.01" min="0" name="machine_rate" class="form-control form-control-sm"
                               value="{{ number_format($card['machine_rate'], 2, '.', '') }}" required>
                    </div>
                    <div>
                        <label class="form-label">制造费用费率</label>
                        <input type="number" step="0.01" min="0" name="overhead_rate" class="form-control form-control-sm"
                               value="{{ number_format($card['overhead_rate'], 2, '.', '') }}" required>
                    </div>
                    <div><button class="btn btn-sm btn-primary">保存</button></div>
                </form>
            @endforeach
        </div>
    @endif

    <div class="mes-card ct-hint">
        <div style="font-weight:600;color:#52637a;margin-bottom:6px">归集口径</div>
        1. 材料成本 = 领料行已发数量 × 物料标准单价，再按产出进度（完成数 ÷ 计划数）结转到工单；已领未产部分列为「在制材料」，完工后自动全额结转。<br>
        2. 人工 / 机器 / 制造费用 = 报工分钟 ÷ 60 × 工作中心费率；未报工但已产出的工序按「标准单件工时 × 完成数」计提，报工补齐后自动转为实际。<br>
        3. 标准成本 = BOM 用量（含损耗）× 完成数 × 标准单价 + 标准工时 × 完成数 × 费率；无 BOM 的工单不做差异对比。<br>
        4. 其他费用为手工条目（外协、运输、返工、能耗分摊），可为负数用于冲销；本页不做成本结转凭证，也不回写 ERP 总账。
    </div>
@endsection
