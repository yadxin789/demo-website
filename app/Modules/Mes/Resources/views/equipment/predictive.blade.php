@extends('mes::layouts.app')

@section('title', '预测性维护')
@section('sub', '设备遥测趋势 · 健康评分 · 越线预测 · 保养建议')

@push('styles')
    <style>
        .pd-kpi-num { font-size: 24px; font-weight: 700; line-height: 1.4; }
        .pd-filters { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-bottom: 14px; }
        .pd-filters .spacer { margin-left: auto; }
        .pd-list { display: grid; gap: 12px; }
        .pd-row { background: #fff; border: 1px solid #e3e8f0; border-radius: 10px; padding: 14px 16px; border-left: 4px solid #adb5bd; }
        .pd-row.critical { border-left-color: #d6336c; }
        .pd-row.warning { border-left-color: #f08c00; }
        .pd-row.watch { border-left-color: #1c7ed6; }
        .pd-row.healthy { border-left-color: #2b8a3e; }
        .pd-row.unmonitored { border-left-color: #adb5bd; background: #fbfcfd; }
        .pd-head { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
        .pd-title { min-width: 210px; }
        .pd-title b { color: #16233f; font-size: 14px; }
        .pd-title .sub { font-size: 12px; color: #8a97a8; margin-top: 2px; }
        .pd-score { display: flex; align-items: center; gap: 8px; min-width: 190px; }
        .pd-score .v { width: 44px; font-weight: 700; font-variant-numeric: tabular-nums; }
        .pd-score .track { width: 96px; height: 8px; background: #edf1f7; border-radius: 6px; overflow: hidden; }
        .pd-score .fill { height: 100%; border-radius: 6px; background: #2b8a3e; }
        .pd-row.critical .pd-score .fill { background: #d6336c; }
        .pd-row.warning .pd-score .fill { background: #f08c00; }
        .pd-row.watch .pd-score .fill { background: #1c7ed6; }
        .pd-row.unmonitored .pd-score .fill { background: #adb5bd; }
        .pd-metrics { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-top: 12px; }
        .pd-metric { border: 1px solid #e9edf4; border-radius: 8px; padding: 10px 11px; background: #fbfcfe; }
        .pd-metric .top { display: flex; align-items: center; justify-content: space-between; gap: 8px; font-size: 12px; }
        .pd-metric .name { font-weight: 600; color: #3b4a61; }
        .pd-metric .val { font-size: 19px; font-weight: 700; color: #16233f; margin-top: 3px; }
        .pd-metric .val small { font-size: 11px; font-weight: 400; color: #8a97a8; }
        .pd-metric .meta { display: flex; justify-content: space-between; gap: 6px; font-size: 11px; color: #8a97a8; margin-top: 4px; }
        .pd-metric svg { width: 100%; height: 34px; margin-top: 4px; display: block; }
        .pd-badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; line-height: 1.7; white-space: nowrap; }
        .pd-badge.normal { background: #e6f6ea; color: #237032; }
        .pd-badge.warning { background: #fff3e2; color: #a85700; }
        .pd-badge.alarm { background: #ffe9ef; color: #b0254d; }
        .pd-risk { font-size: 12px; padding: 3px 10px; border-radius: 999px; }
        .pd-risk.critical { background: #ffe9ef; color: #b0254d; }
        .pd-risk.warning { background: #fff3e2; color: #a85700; }
        .pd-risk.watch { background: #e7f1ff; color: #1c5fa8; }
        .pd-risk.healthy { background: #e6f6ea; color: #237032; }
        .pd-risk.unmonitored { background: #eceff4; color: #5b6a7f; }
        .pd-suggest { margin-top: 11px; background: #f7f9fc; border-radius: 8px; padding: 9px 12px; font-size: 12px; color: #52637a; line-height: 1.7; }
        .pd-suggest i { color: #c77400; margin-right: 5px; }
        .pd-config { display: grid; grid-template-columns: 1.2fr 1fr 1fr .8fr repeat(4, .8fr) .7fr .7fr; gap: 8px; align-items: end; }
        .pd-config .form-label { font-size: 11px; color: #6b7a90; margin-bottom: 3px; }
        .pd-config .btn { height: 31px; }
        .pd-empty { text-align: center; color: #8a97a8; padding: 36px 10px; }

        @media (max-width: 1100px) { .pd-metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); } .pd-config { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (max-width: 640px) {
            .mes-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
            .mes-kpi { padding: 10px 12px; }
            .pd-kpi-num { font-size: 20px; }
            .pd-title { min-width: 100%; }
            .pd-score { min-width: 100%; }
            .pd-metrics { grid-template-columns: 1fr; }
            .pd-config { grid-template-columns: 1fr 1fr; }
            .pd-head { gap: 8px; }
            .pd-filters .spacer { display: none; }
            .pd-row { padding: 12px; }
        }
    </style>
@endpush

@section('content')
    @php
        $fmt = fn ($v, $d = 1) => $v === null ? '—' : number_format((float) $v, $d);
        $svg = function (array $series) {
            if (count($series) < 2) return '';
            $vals = array_map(fn ($p) => (float) $p['v'], $series);
            $min = min($vals);
            $max = max($vals);
            $range = $max - $min;
            if ($range < 0.0001) $range = 1;
            $n = count($vals);
            $points = [];
            foreach ($vals as $i => $v) {
                $x = $n > 1 ? $i / ($n - 1) * 120 : 0;
                $y = 28 - (($v - $min) / $range) * 24;
                $points[] = round($x, 1) . ',' . round($y, 1);
            }
            return implode(' ', $points);
        };
        $trendText = function ($m) {
            if ($m->slope === null) return '趋势 —';
            $sign = $m->slope > 0 ? '+' : '';
            $abs = abs((float) $m->slope);
            $digits = $abs >= 1 ? 1 : ($abs >= 0.01 ? 2 : 4);
            return '趋势 ' . $sign . number_format((float) $m->slope, $digits) . ($m->unit ? ' ' . $m->unit : '') . '/天';
        };
    @endphp

    <div class="mes-kpis">
        <div class="mes-kpi {{ $summary['monitored'] < $summary['equipments'] ? 'orange' : 'ok' }}">
            <div class="lbl">监测覆盖</div>
            <div class="pd-kpi-num">{{ $summary['monitored'] }}<small>/{{ $summary['equipments'] }}</small></div>
            <div class="hint">已配置阈值设备 · 共 {{ $summary['equipments'] }} 台</div>
        </div>
        <div class="mes-kpi {{ ($summary['critical'] + $summary['warning']) > 0 ? 'bad' : 'ok' }}">
            <div class="lbl">高风险 / 预警</div>
            <div class="pd-kpi-num">{{ $summary['critical'] }}<small>/{{ $summary['warning'] }}</small></div>
            <div class="hint">需停机检查 / 3 天内检修</div>
        </div>
        <div class="mes-kpi {{ ($summary['avg_score'] ?? 100) < 70 ? 'orange' : 'ok' }}">
            <div class="lbl">平均健康分</div>
            <div class="pd-kpi-num">{{ $fmt($summary['avg_score']) }}<small>分</small></div>
            <div class="hint">权重加权 · 已扣近期故障</div>
        </div>
        <div class="mes-kpi {{ $summary['alarms'] > 0 ? 'bad' : ($summary['anomalies'] > 0 ? 'orange' : 'ok') }}">
            <div class="lbl">窗口越界点</div>
            <div class="pd-kpi-num">{{ number_format($summary['anomalies']) }}<small>点</small></div>
            <div class="hint">其中报警 {{ $summary['alarms'] }} 点 · 近 {{ $days }} 天</div>
        </div>
    </div>

    <div class="mes-card">
        <form class="pd-filters" method="get">
            <span style="font-size:12px;color:#8a97a8">窗口</span>
            @foreach ([7 => '7 天', 14 => '14 天', 30 => '30 天'] as $d => $label)
                <a href="?days={{ $d }}&risk={{ $risk }}&work_center={{ $wc }}"
                   class="btn btn-sm {{ $days === $d ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $label }}</a>
            @endforeach
            <select name="risk" class="form-select form-select-sm" style="width:130px" onchange="this.form.submit()">
                <option value="">全部风险</option>
                @foreach ($riskLabels as $key => $label)
                    <option value="{{ $key }}" @selected($risk === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="work_center" class="form-select form-select-sm" style="width:150px" onchange="this.form.submit()">
                <option value="">全部工作中心</option>
                @foreach ($centers as $center)
                    <option value="{{ $center->id }}" @selected((string) $wc === (string) $center->id)>{{ $center->name }}</option>
                @endforeach
            </select>
            <input type="hidden" name="days" value="{{ $days }}">
            <span class="spacer"></span>
            <span style="font-size:12px;color:#8a97a8">{{ $from->format('m-d') }} 起 · {{ $orgLabel }}</span>
        </form>

        @if ($rows->isEmpty())
            <div class="pd-empty">
                <i class="fa-solid fa-chart-line" style="font-size:28px;color:#c5cfdd"></i>
                <div style="margin-top:8px">当前筛选没有设备。换个风险等级或工作中心看看。</div>
            </div>
        @else
            <div class="pd-list">
                @foreach ($rows as $row)
                    <div class="pd-row {{ $row->risk }}">
                        <div class="pd-head">
                            <div class="pd-title">
                                <b>{{ $row->equipment->code }}</b>
                                <span style="font-size:13px;color:#52637a"> · {{ $row->equipment->name }}</span>
                                <div class="sub">
                                    {{ $row->equipment->workCenter?->name ?? '未分配工作中心' }}
                                    @if ($row->open_repair) · <span style="color:#c92a2a">有未闭环报修</span> @endif
                                </div>
                            </div>
                            <div class="pd-score">
                                <span class="v">{{ $fmt($row->score) }}</span>
                                <span class="track"><span class="fill" style="width:{{ max(0, min(100, (float) ($row->score ?? 0))) }}%"></span></span>
                                <span style="font-size:11px;color:#8a97a8">分</span>
                            </div>
                            <span class="pd-risk {{ $row->risk }}">{{ $row->risk_label }}</span>
                            <span style="font-size:11px;color:#8a97a8">{{ $row->metric_count }} 项监测 · 越界 {{ $row->anomaly_count }}</span>
                        </div>

                        @if ($row->metric_count > 0)
                            <div class="pd-metrics">
                                @foreach ($row->metrics as $metric)
                                    <div class="pd-metric">
                                        <div class="top">
                                            <span class="name">{{ $metric->label }}</span>
                                            <span class="pd-badge {{ $metric->state }}">{{ $metric->state_label }}</span>
                                        </div>
                                        <div class="val">
                                            {{ $metric->latest === null ? '—' : number_format($metric->latest, abs((float) $metric->latest) >= 10 ? 1 : 2) }}
                                            <small>{{ $metric->unit }}</small>
                                        </div>
                                        <svg viewBox="0 0 120 32" preserveAspectRatio="none" aria-hidden="true">
                                            <polyline points="{{ $svg($metric->series) }}" fill="none"
                                                      stroke="{{ $metric->state === 'alarm' ? '#d6336c' : ($metric->state === 'warning' ? '#f08c00' : '#2f9e63') }}"
                                                      stroke-width="2" stroke-linecap="round"></polyline>
                                        </svg>
                                        <div class="meta">
                                            <span>{{ $trendText($metric) }}</span>
                                            <span>
                                                @if ($metric->days_to_warning === 0)
                                                    已越线
                                                @elseif ($metric->days_to_warning !== null && $metric->days_to_warning <= 90)
                                                    {{ $metric->days_to_warning }} 天后越线
                                                @else
                                                    区间 {{ $fmt($metric->min) }}–{{ $fmt($metric->max) }}
                                                @endif
                                            </span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <div class="pd-suggest"><i class="fa-solid fa-screwdriver-wrench"></i>{{ $row->suggestion }}</div>
                        @else
                            <div class="pd-suggest" style="background:#fff8e8"><i class="fa-solid fa-triangle-exclamation"></i>{{ $row->suggestion }}</div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    @if ($canManage)
        <div class="mes-card">
            <div style="font-weight:600;margin-bottom:4px">健康阈值维护</div>
            <div style="font-size:12px;color:#8593a8;margin-bottom:12px">
                同一设备 + 指标编码覆盖保存；留空表示该侧不设限。建议先按设备手册设预警线，再设报警线。
            </div>
            <form method="post" action="{{ route('mes.equipment.health-profiles.store') }}" class="pd-config">
                @csrf
                <div>
                    <label class="form-label">设备</label>
                    <select name="equipment_id" class="form-select form-select-sm" required>
                        @foreach ($allEquipments as $item)
                            <option value="{{ $item->id }}">{{ $item->code }} · {{ $item->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label">指标编码</label>
                    <input name="metric" class="form-control form-control-sm" placeholder="vibration" required
                           list="pd-metric-list" pattern="[a-z0-9_]+">
                    <datalist id="pd-metric-list">
                        <option value="vibration"></option>
                        <option value="motor_temp"></option>
                        <option value="zone_temp"></option>
                        <option value="air_pressure"></option>
                        <option value="test_current"></option>
                    </datalist>
                </div>
                <div>
                    <label class="form-label">指标名称</label>
                    <input name="label" class="form-control form-control-sm" placeholder="主轴振动" maxlength="32" required>
                </div>
                <div>
                    <label class="form-label">单位</label>
                    <input name="unit" class="form-control form-control-sm" placeholder="mm/s" maxlength="16">
                </div>
                <div>
                    <label class="form-label">预警下限</label>
                    <input type="number" step="0.0001" name="warning_low" class="form-control form-control-sm">
                </div>
                <div>
                    <label class="form-label">预警上限</label>
                    <input type="number" step="0.0001" name="warning_high" class="form-control form-control-sm">
                </div>
                <div>
                    <label class="form-label">报警下限</label>
                    <input type="number" step="0.0001" name="alarm_low" class="form-control form-control-sm">
                </div>
                <div>
                    <label class="form-label">报警上限</label>
                    <input type="number" step="0.0001" name="alarm_high" class="form-control form-control-sm">
                </div>
                <div>
                    <label class="form-label">权重</label>
                    <select name="weight" class="form-select form-select-sm">
                        @foreach ([1, 2, 3, 4, 5] as $w)
                            <option value="{{ $w }}" @selected($w === 3)>{{ $w }}</option>
                        @endforeach
                    </select>
                </div>
                <div><button class="btn btn-sm btn-primary w-100">保存阈值</button></div>
            </form>
        </div>
    @endif

    <div class="mes-card" style="font-size:12px;color:#7b8899;line-height:1.8">
        <div style="font-weight:600;color:#3b4a61;margin-bottom:4px">评分口径</div>
        指标分从 100 起扣：报警 −50、预警 −25、越界比例最多 −15、14 天内越线 −8~−12、波动与日变化过大 −4~−18；
        设备分按指标权重加权，再按近期报修次数与未闭环状态最多扣 25 分。≥85 良好，70–84 关注，55–69 预警，&lt;55 高风险。
        预测只按窗口斜率直线外推，不替代振动频谱、油液分析等专业诊断；阈值在设备健康配置中维护，系统不会自动停机或自动开单。
    </div>
@endsection
