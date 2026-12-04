@extends('mes::layouts.app')

@section('title', '工单成本明细')
@section('sub', $row['order_no'].' · '.$row['product_name'])

@push('styles')
    <style>
        .cs-kpi-num { font-size: 20px; font-weight: 700; line-height: 1.45; font-variant-numeric: tabular-nums; }
        .cs-kpi-num small { font-size: 11px; font-weight: 500; color: #8a97a8; margin-left: 2px; }
        .cs-head { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
        .cs-head .order { font-family: ui-monospace, Consolas, monospace; font-size: 20px; font-weight: 700; color: #16233f; }
        .cs-meta { display: flex; gap: 18px; flex-wrap: wrap; font-size: 12px; color: #52637a; margin-top: 8px; }
        .cs-meta b { color: #16233f; font-variant-numeric: tabular-nums; }
        .cs-bar { display: flex; height: 16px; border-radius: 8px; overflow: hidden; background: #eef2f8; }
        .cs-bar span { display: block; height: 100%; }
        .cs-legend { display: flex; gap: 16px; flex-wrap: wrap; margin-top: 10px; font-size: 12px; color: #52637a; }
        .cs-legend i { display: inline-block; width: 9px; height: 9px; border-radius: 2px; margin-right: 5px; }
        .cs-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .cs-tbl-wrap { overflow-x: auto; }
        .cs-tbl-wrap .mes-table { min-width: 620px; }
        .cs-badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; line-height: 1.7; }
        .cs-badge.pending { background: #eceff4; color: #5b6a7f; }
        .cs-badge.wip { background: #fff4e0; color: #a85700; }
        .cs-badge.settled { background: #e6f6ea; color: #237032; }
        .cs-badge.over { background: #ffe9ef; color: #b0254d; }
        .cs-badge.under { background: #e7f1ff; color: #1c5fa8; }
        .cs-badge.flat { background: #eceff4; color: #5b6a7f; }
        .cs-entry-form { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; align-items: end; }
        .cs-entry-form .span-2 { grid-column: 1 / -1; }
        .cs-entry-form .form-label { font-size: 11px; color: #6b7a90; margin-bottom: 3px; }
        .cs-hint { font-size: 12px; color: #52637a; line-height: 1.85; background: #f7f9fc; border-radius: 8px; padding: 10px 12px; }
        .cs-hint i { color: #c77400; margin-right: 5px; }
        .cs-note { font-size: 12px; color: #7b8899; line-height: 1.8; }

        @media (max-width: 1100px) { .cs-grid { grid-template-columns: 1fr; } .cs-entry-form { grid-template-columns: 1fr 1fr 1fr; } }
        @media (max-width: 640px) {
            .mes-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
            .mes-kpi { padding: 10px 12px; }
            .cs-kpi-num { font-size: 17px; }
            .cs-entry-form { grid-template-columns: 1fr 1fr; }
            .cs-entry-form .btn { width: 100%; }
        }
    </style>
@endpush

@section('content')
    @php
        $money = fn ($v, $d = 2) => $v === null ? '—' : number_format((float) $v, $d);
        $pct = fn ($v) => $v === null ? '—' : number_format((float) $v, 1).'%';
        $varianceClass = $row['variance_rate'] === null ? 'flat' : ($row['variance_rate'] > 5 ? 'over' : ($row['variance_rate'] < -5 ? 'under' : 'flat'));
        $varianceText = $row['variance_rate'] === null ? '暂不对比' : ($row['variance_rate'] > 5 ? '超支' : ($row['variance_rate'] < -5 ? '低于标准' : '正常'));
        $conversion = $row['labor_cost'] + $row['machine_cost'] + $row['overhead_cost'] + $row['other_cost'];
        $composition = [
            ['label' => '材料', 'value' => $row['material_cost'], 'color' => '#1c7ed6'],
            ['label' => '人工', 'value' => $row['labor_cost'], 'color' => '#2f9e63'],
            ['label' => '机器', 'value' => $row['machine_cost'], 'color' => '#f08c00'],
            ['label' => '制造费用', 'value' => $row['overhead_cost'], 'color' => '#7048e8'],
            ['label' => '其他', 'value' => $row['other_cost'], 'color' => '#868e96'],
        ];
        $stdRows = [
            ['label' => '材料', 'std' => $row['std_material_cost'], 'act' => $row['material_cost']],
            ['label' => '人工', 'std' => $row['std_labor_cost'], 'act' => $row['labor_cost']],
            ['label' => '机器', 'std' => $row['std_machine_cost'], 'act' => $row['machine_cost']],
            ['label' => '制造费用', 'std' => $row['std_overhead_cost'], 'act' => $row['overhead_cost']],
            ['label' => '其他', 'std' => null, 'act' => $row['other_cost']],
        ];
    @endphp

    <div class="mes-card">
        <div class="cs-head">
            <div>
                <div class="order">{{ $row['order_no'] }}</div>
                <div style="font-size:13px;color:#52637a;margin-top:2px">
                    {{ $row['product_code'] }} · {{ $row['product_name'] }}
                    @if ($row['customer']) · 客户 {{ $row['customer'] }} @endif
                </div>
            </div>
            <span class="cs-badge {{ $row['cost_status'] }}">{{ $row['cost_status_label'] }}</span>
            @if ($row['accrued_minutes'] > 0)
                <span class="cs-badge wip">含标准工时计提</span>
            @endif
            @if ($row['default_rate_centers'])
                <span class="cs-badge flat" title="{{ implode('、', $row['default_rate_centers']) }}">部分工作中心用默认费率</span>
            @endif
            <span style="margin-left:auto">
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.cost.index') }}">返回成本总览</a>
            </span>
        </div>
        <div class="cs-meta">
            <span>计划 <b>{{ number_format($row['plan_qty'], 0) }}</b> 件</span>
            <span>完成 <b>{{ number_format($row['done_qty'], 0) }}</b> 件</span>
            <span>不良 <b>{{ number_format($row['defect_qty'], 0) }}</b> 件</span>
            <span>标准工时 <b>{{ number_format($row['std_minutes'] / 60, 1) }}</b> 小时</span>
            <span>报工工时 <b>{{ number_format($row['actual_minutes'] / 60, 1) }}</b> 小时</span>
            <span>计提工时 <b>{{ number_format($row['accrued_minutes'] / 60, 1) }}</b> 小时</span>
            <span>报工覆盖 <b>{{ $pct($row['coverage']) }}</b></span>
            <span>工厂 <b>{{ $order->factory?->name ?? '—' }}</b></span>
        </div>
    </div>

    <div class="mes-kpis">
        <div class="mes-kpi">
            <div class="lbl">材料成本</div>
            <div class="cs-kpi-num">{{ $money($row['material_cost']) }}<small>元</small></div>
            <div class="hint">{{ count($row['material_lines']) }} 条领料行 · 领料 {{ $money($row['issued_material_cost']) }}@if ($row['wip_material_cost'] > 0) · 在制 {{ $money($row['wip_material_cost']) }}@endif</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">人工成本</div>
            <div class="cs-kpi-num">{{ $money($row['labor_cost']) }}<small>元</small></div>
            <div class="hint">{{ number_format(($row['actual_minutes'] + $row['accrued_minutes']) / 60, 1) }} 小时 × 费率</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">机器成本</div>
            <div class="cs-kpi-num">{{ $money($row['machine_cost']) }}<small>元</small></div>
            <div class="hint">按工时 × 机器费率</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">制造费用</div>
            <div class="cs-kpi-num">{{ $money($row['overhead_cost']) }}<small>元</small></div>
            <div class="hint">按工时 × 费用费率</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">其他费用</div>
            <div class="cs-kpi-num">{{ $money($row['other_cost']) }}<small>元</small></div>
            <div class="hint">{{ count($row['entries']) }} 条手工条目</div>
        </div>
        <div class="mes-kpi {{ $varianceClass === 'over' ? 'bad' : ($row['variance'] === null ? '' : 'ok') }}">
            <div class="lbl">总成本 / 单位成本</div>
            <div class="cs-kpi-num">{{ $money($row['total_cost']) }}<small>元</small></div>
            <div class="hint">单位 {{ $row['unit_cost'] === null ? '—' : $money($row['unit_cost']).' 元/件' }}</div>
        </div>
    </div>

    <div class="mes-card">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:8px">
            <div>
                <div style="font-weight:600;font-size:14px">成本构成</div>
                <div class="cs-note">材料 {{ $money($row['material_cost']) }} · 转换成本 {{ $money($conversion) }}</div>
            </div>
            <span class="cs-badge {{ $varianceClass }}">
                标准 {{ $row['has_standard'] && $row['done_qty'] > 0 ? $money($row['std_total_cost']) : '—' }}
                · 差异 {{ $row['variance'] === null ? '—' : $money($row['variance']) }}
                · {{ $varianceText }}
            </span>
        </div>
        <div class="cs-bar">
            @foreach ($composition as $item)
                @if ($row['total_cost'] > 0 && $item['value'] > 0)
                    <span style="width:{{ round($item['value'] / $row['total_cost'] * 100, 1) }}%;background:{{ $item['color'] }}"
                          title="{{ $item['label'] }} {{ $money($item['value']) }}"></span>
                @endif
            @endforeach
        </div>
        <div class="cs-legend">
            @foreach ($composition as $item)
                <span><i style="background:{{ $item['color'] }}"></i>{{ $item['label'] }}
                    <b>{{ $money($item['value']) }}</b>
                    <span class="cs-note">{{ $row['total_cost'] > 0 ? number_format($item['value'] / $row['total_cost'] * 100, 1) : '0.0' }}%</span>
                </span>
            @endforeach
        </div>
    </div>

    <div class="cs-grid">
        <div class="mes-card">
            <div style="font-weight:600;font-size:14px;margin-bottom:4px">标准 vs 实际</div>
            <div class="cs-note" style="margin-bottom:10px">标准按 BOM 用量与标准工时 × 完成数计算；无 BOM 时不做差异对比</div>
            @if (! $row['has_standard'])
                <div class="mes-empty">该工单未关联 BOM，无法计算标准成本。</div>
            @else
                <div class="cs-tbl-wrap">
                    <table class="mes-table" style="min-width:0">
                        <thead>
                        <tr><th>项目</th><th class="num">标准</th><th class="num">实际</th><th class="num">差异</th><th class="num">差异率</th></tr>
                        </thead>
                        <tbody>
                        @foreach ($stdRows as $item)
                            @php
                                $diff = $item['std'] === null ? null : round($item['act'] - $item['std'], 2);
                                $rate = ($item['std'] !== null && $item['std'] > 0) ? round($diff / $item['std'] * 100, 1) : null;
                            @endphp
                            <tr>
                                <td>{{ $item['label'] }}</td>
                                <td class="num">{{ $item['std'] === null ? '—' : $money($item['std']) }}</td>
                                <td class="num">{{ $money($item['act']) }}</td>
                                <td class="num" style="color:{{ $diff !== null && $diff > 0 ? '#b0254d' : ($diff !== null && $diff < 0 ? '#1c5fa8' : '#52637a') }}">
                                    {{ $diff === null ? '—' : $money($diff) }}
                                </td>
                                <td class="num">{{ $rate === null ? '—' : number_format($rate, 1).'%' }}</td>
                            </tr>
                        @endforeach
                        <tr style="background:#fafbfd">
                            <td style="font-weight:600">合计</td>
                            <td class="num" style="font-weight:600">{{ $money($row['std_total_cost']) }}</td>
                            <td class="num" style="font-weight:600">{{ $money($row['total_cost']) }}</td>
                            <td class="num" style="font-weight:600">{{ $row['variance'] === null ? '—' : $money($row['variance']) }}</td>
                            <td class="num" style="font-weight:600">{{ $row['variance_rate'] === null ? '—' : number_format($row['variance_rate'], 1).'%' }}</td>
                        </tr>
                        </tbody>
                    </table>
                </div>
            @endif
            <div class="cs-hint" style="margin-top:10px"><i class="fa-solid fa-lightbulb"></i>{{ $row['hint'] }}</div>
        </div>

        <div class="mes-card">
            <div style="font-weight:600;font-size:14px;margin-bottom:4px">费用条目</div>
            <div class="cs-note" style="margin-bottom:10px">外协加工、运输、返工、能耗分摊等无法从领料与报工推导的费用；负数用于冲销</div>
            @if (empty($row['entries']))
                <div class="mes-empty">暂无手工费用条目。</div>
            @else
                <div class="cs-tbl-wrap">
                    <table class="mes-table" style="min-width:0">
                        <thead>
                        <tr><th>日期</th><th>类型</th><th>费用名称</th><th class="num">金额</th><th></th></tr>
                        </thead>
                        <tbody>
                        @foreach ($row['entries'] as $entry)
                            <tr>
                                <td>{{ $entry['occurred_on'] ?? '—' }}</td>
                                <td>{{ $entry['type_label'] }}</td>
                                <td>
                                    {{ $entry['label'] }}
                                    @if ($entry['note'])
                                        <div class="cs-note">{{ \Illuminate\Support\Str::limit($entry['note'], 20) }}</div>
                                    @endif
                                </td>
                                <td class="num" style="color:{{ $entry['amount'] < 0 ? '#1c5fa8' : '#16233f' }}">{{ $money($entry['amount']) }}</td>
                                <td>
                                    @if ($canManage)
                                        <form method="post" action="{{ route('mes.cost.entries.destroy', $entry['id']) }}"
                                              onsubmit="return confirm('确认删除这条费用条目？');">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger">删除</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($canManage)
                <form method="post" action="{{ route('mes.cost.entries.store') }}" class="cs-entry-form" style="margin-top:12px">
                    @csrf
                    <input type="hidden" name="work_order_id" value="{{ $row['id'] }}">
                    <div>
                        <label class="form-label">类型</label>
                        <select name="type" class="form-select form-select-sm">
                            @foreach ($entryTypes as $key => $label)
                                <option value="{{ $key }}" @selected($key === 'other')>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="span-2">
                        <label class="form-label">费用名称</label>
                        <input name="label" class="form-control form-control-sm" maxlength="80" placeholder="外协加工费" required>
                    </div>
                    <div>
                        <label class="form-label">金额（元）</label>
                        <input type="number" step="0.01" name="amount" class="form-control form-control-sm" placeholder="1200" required>
                    </div>
                    <div>
                        <label class="form-label">发生日期</label>
                        <input type="date" name="occurred_on" class="form-control form-control-sm" value="{{ now()->toDateString() }}">
                    </div>
                    <div class="span-2">
                        <label class="form-label">备注</label>
                        <input name="note" class="form-control form-control-sm" maxlength="200" placeholder="选填">
                    </div>
                    <div class="span-2"><button class="btn btn-sm btn-primary w-100">登记费用</button></div>
                </form>
            @endif
        </div>
    </div>

    <div class="mes-card">
        <div style="font-weight:600;font-size:14px;margin-bottom:10px">工序工时与转换成本</div>
        <div class="cs-tbl-wrap">
            <table class="mes-table">
                <thead>
                <tr>
                    <th>工序</th>
                    <th>工作中心</th>
                    <th class="num">完成数</th>
                    <th class="num">单件标准工时</th>
                    <th class="num">报工分钟</th>
                    <th class="num">计提分钟</th>
                    <th class="num">人工</th>
                    <th class="num">机器</th>
                    <th class="num">制造费用</th>
                    <th class="num">小计</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($row['labor_rows'] as $line)
                    <tr>
                        <td>
                            <span style="font-family:ui-monospace,Consolas,monospace;font-size:12px;color:#8a97a8">OP{{ $line['op_no'] }}</span>
                            {{ $line['op_name'] }}
                        </td>
                        <td>
                            {{ $line['work_center'] }}
                            @if ($line['default_rate'])
                                <div class="cs-note" style="color:#a85700">默认费率</div>
                            @endif
                        </td>
                        <td class="num">{{ number_format($line['done_qty'], 0) }}</td>
                        <td class="num">{{ number_format($line['std_minutes'], 2) }}</td>
                        <td class="num">{{ number_format($line['actual_minutes'], 1) }}</td>
                        <td class="num" style="color:{{ $line['accrued_minutes'] > 0 ? '#a85700' : '#52637a' }}">{{ number_format($line['accrued_minutes'], 1) }}</td>
                        <td class="num">{{ $money($line['labor_cost']) }}</td>
                        <td class="num">{{ $money($line['machine_cost']) }}</td>
                        <td class="num">{{ $money($line['overhead_cost']) }}</td>
                        <td class="num" style="font-weight:600">{{ $money($line['total_cost']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="mes-card">
        <div style="font-weight:600;font-size:14px;margin-bottom:10px">材料明细（领料量 × 标准单价，按产出 {{ $row['progress'] }}% 结转）</div>
        @if (empty($row['material_lines']))
            <div class="mes-empty">该工单暂无领料记录，材料成本为 0。</div>
        @else
            <div class="cs-tbl-wrap">
                <table class="mes-table">
                    <thead>
                    <tr><th>领料单</th><th>物料</th><th>规格</th><th class="num">领用量</th><th>单位</th><th class="num">标准单价</th><th class="num">领料金额</th><th class="num">结转到成本</th><th class="num">占比</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($row['material_lines'] as $line)
                        <tr>
                            <td style="font-family:ui-monospace,Consolas,monospace;font-size:12px;color:#8a97a8">{{ $line['issue_no'] }}</td>
                            <td>
                                <div style="font-size:12px">{{ $line['material_code'] }}</div>
                                <div class="cs-note">{{ \Illuminate\Support\Str::limit($line['material_name'], 14) }}</div>
                            </td>
                            <td class="cs-note">{{ $line['spec'] ?: '—' }}</td>
                            <td class="num">{{ rtrim(rtrim(number_format($line['qty'], 3, '.', ''), '0'), '.') }}</td>
                            <td>{{ $line['unit'] }}</td>
                            <td class="num">{{ $money($line['unit_cost']) }}</td>
                            <td class="num">{{ $money($line['amount']) }}</td>
                            <td class="num" style="font-weight:600">{{ $money($line['allocated'] ?? $line['amount']) }}</td>
                            <td class="num">{{ $row['material_cost'] > 0 ? number_format($line['amount'] / $row['material_cost'] * 100, 1) : '0.0' }}%</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="mes-card cs-note">
        归集口径：材料按已发数量 × 标准单价，再按产出进度（{{ $row['progress'] }}%）结转到工单，未产出部分 {{ $money($row['wip_material_cost']) }} 元列为在制材料；
        人工、机器、制造费用按（报工分钟 + 计提分钟）÷ 60 × 工作中心费率；
        未报工但已产出的工序按标准工时计提，报工补齐后自动转为实际。差异 = 实际 − 标准，仅对已产出且有 BOM 的工单计算。
        本页不做成本结转凭证、不回写总账，也不改变工单与库存状态。
    </div>
@endsection
