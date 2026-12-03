@extends('mes::layouts.app')

@section('title', '能源与环境')
@section('sub', '水电气能耗 · 单位能耗 · 温湿度与洁净度 · 阈值预警')

@php
    $fmt = fn ($v, int $d = 1) => $v === null ? '—' : number_format((float) $v, $d);
    $unitText = fn (string $u) => $u === 'm3' ? 'm³' : $u;
    $maxCost = max(1, collect($dashboard['daily'])->max('cost') ?? 0);
    $typeColors = ['electricity' => '#1c7ed6', 'water' => '#1098ad', 'gas' => '#e8590c', 'compressed_air' => '#5f3dc4'];
    $typeIcons = ['electricity' => 'fa-bolt', 'water' => 'fa-droplet', 'gas' => 'fa-fire-flame-simple', 'compressed_air' => 'fa-wind'];@endphp

@push('styles')
    <style>
        .en-hero {
            display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap;
            padding: 16px 18px; border-radius: 12px; color: #fff;
            background: linear-gradient(120deg, #14295f, #1b5a8a 55%, #1b8a8a);
        }
        .en-hero .t { font-size: 18px; font-weight: 700; letter-spacing: .02em; }
        .en-hero .s { font-size: 12px; opacity: .8; margin-top: 4px; }
        .en-hero .pill { background: rgba(255,255,255,.14); border: 1px solid rgba(255,255,255,.2); border-radius: 999px; padding: 6px 12px; font-size: 12px; }
        .en-types { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; }
        .en-type { background: #fff; border: 1px solid var(--mes-line); border-radius: 10px; padding: 14px 16px; }
        .en-type .h { display: flex; align-items: center; gap: 8px; color: #6b7a90; font-size: 12px; }
        .en-type .v { font-size: 24px; font-weight: 700; margin-top: 8px; font-variant-numeric: tabular-nums; }
        .en-type .v small { font-size: 12px; font-weight: 500; color: #6b7a90; margin-left: 3px; }
        .en-type .c { font-size: 12px; color: #8593a8; margin-top: 4px; }
        .en-type .ico { width: 30px; height: 30px; display: inline-flex; align-items: center; justify-content: center; border-radius: 8px; color: #fff; }
        .en-bars { display: flex; align-items: flex-end; gap: 8px; height: 190px; padding: 10px 4px 0; overflow-x: auto; }
        .en-col { flex: 1 0 26px; min-width: 26px; height: 100%; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; }
        .en-cost { font-size: 11px; color: #4a5568; margin-bottom: 4px; white-space: nowrap; }
        .en-bar { width: 100%; max-width: 42px; min-height: 3px; border-radius: 6px 6px 0 0; background: linear-gradient(180deg, #4dabf7, #1864ab); }
        .en-date { font-size: 11px; color: #8593a8; margin-top: 7px; white-space: nowrap; }
        .en-quota { min-width: 110px; }
        .en-quota .bar { height: 6px; border-radius: 3px; background: #edf0f6; overflow: hidden; margin-top: 4px; }
        .en-quota .bar > span { display: block; height: 100%; background: #2b8a3e; }
        .en-quota .bar > span.near { background: #e67700; }
        .en-quota .bar > span.over { background: #c92a2a; }
        .en-badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; line-height: 1.6; }
        .en-badge.ok { background: #e6f7ec; color: #227a39; }
        .en-badge.near { background: #fff4e0; color: #b36b00; }
        .en-badge.over, .en-badge.alarm { background: #ffe9ef; color: #a61e4d; }
        .en-badge.warn, .en-badge.warning { background: #fff4e0; color: #b36b00; }
        .en-badge.off { background: #eceff4; color: #5b6a7f; }
        .env-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
        .env-card { border: 1px solid var(--mes-line); border-top: 3px solid #2b8a3e; border-radius: 10px; padding: 14px 16px; background: #fff; }
        .env-card.warning { border-top-color: #e67700; }
        .env-card.alarm { border-top-color: #c92a2a; background: #fffafb; }
        .env-card .top { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
        .env-card .zone { font-weight: 700; color: #16233f; }
        .env-card .code { font-size: 11px; color: #8593a8; font-family: ui-monospace, Consolas, monospace; }
        .env-metrics { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin: 12px 0 8px; }
        .env-m { background: #f7f9fc; border-radius: 8px; padding: 8px 10px; }
        .env-m .l { font-size: 11px; color: #8593a8; }
        .env-m .v { font-size: 18px; font-weight: 700; color: #16233f; }
        .env-m .v small { font-size: 10px; color: #8593a8; font-weight: 500; }
        .env-card .th { font-size: 11px; color: #6b7a90; line-height: 1.7; }
        .en-forms { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        @media (max-width: 1100px) {
            .env-grid { grid-template-columns: 1fr; }
            .en-forms { grid-template-columns: 1fr; }
        }
        @media (max-width: 640px) {
            .mes-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
            .mes-kpi { padding: 10px 12px; }
            .mes-kpi .num { font-size: 21px; }
            .env-metrics { grid-template-columns: 1fr; }
            .en-hero { padding: 14px; }
        }
    </style>
@endpush

@section('content')
    @include('mes::partials.org-scope-banner')

    <div class="en-hero">
        <div>
            <div class="t"><i class="fa-solid fa-bolt me-2"></i>能源与环境监控</div>
            <div class="s">{{ $orgLabel }} · 水电气与压缩空气 · 车间温湿度 / 洁净度 · 数据来自 IoT 网关或手工补录</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <span class="pill"><i class="fa-solid fa-gauge-high me-1"></i>{{ $dashboard['stats']['active_meters'] }} / {{ $dashboard['stats']['meters'] }} 块表计在线</span>
            <span class="pill"><i class="fa-solid fa-temperature-half me-1"></i>{{ $environment['stats']['active_sensors'] }} / {{ $environment['stats']['sensors'] }} 个环境点位</span>
        </div>
    </div>

    <div class="mes-kpis">
        <div class="mes-kpi">
            <div class="lbl">今日电耗</div>
            <div class="num">{{ $fmt($dashboard['stats']['today_electricity'], 0) }}<small>kWh</small></div>
            <div class="hint">今日 00:00 起累计 · 电力表</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">今日能耗成本</div>
            <div class="num">¥{{ $fmt($dashboard['stats']['today_cost'], 0) }}</div>
            <div class="hint">电 / 水 / 气 / 压缩空气合计</div>
        </div>
        <div class="mes-kpi {{ ($dashboard['stats']['unit_energy'] ?? 0) > 4 ? 'orange' : 'ok' }}">
            <div class="lbl">单位电耗</div>
            <div class="num">{{ $fmt($dashboard['stats']['unit_energy'], 2) }}<small>kWh/件</small></div>
            <div class="hint">近 {{ $days }} 日电力 ÷ 合格产出 {{ $fmt($dashboard['stats']['output'], 0) }} 件</div>
        </div>
        <div class="mes-kpi {{ $environment['stats']['alarm_24h'] > 0 ? 'bad' : ($environment['stats']['abnormal_24h'] > 0 ? 'orange' : 'ok') }}">
            <div class="lbl">环境异常</div>
            <div class="num">{{ $environment['stats']['abnormal_24h'] }}</div>
            <div class="hint">近 24h 预警+报警 · 其中报警 {{ $environment['stats']['alarm_24h'] }} 条</div>
        </div>
    </div>

    <div class="en-types">
        @foreach ($dashboard['type_totals'] as $type)
            <div class="en-type">
                <div class="h">
                    <span class="ico" style="background:{{ $typeColors[$type['type']] ?? '#495057' }}">
                        <i class="fa-solid {{ $typeIcons[$type['type']] ?? 'fa-chart-simple' }}"></i>
                    </span>
                    {{ $type['label'] }}
                </div>
                <div class="v">{{ $fmt($type['consumption'], 0) }}<small>{{ $unitText($type['unit']) }}</small></div>
                <div class="c">近 {{ $days }} 日成本 ¥{{ $fmt($type['cost'], 0) }}</div>
            </div>
        @endforeach
    </div>

    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:10px">
            <div>
                <div style="font-weight:600">近 {{ $days }} 日能耗成本</div>
                <div style="font-size:12px; color:#8593a8">按每日区间消费 × 表计单价汇总；柱高按成本相对最大值</div>
            </div>
            <div class="d-flex gap-1">
                @foreach ([7 => '7 天', 14 => '14 天', 30 => '30 天'] as $d => $label)
                    <a href="?days={{ $d }}" class="btn btn-sm {{ $days === $d ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $label }}</a>
                @endforeach
            </div>
        </div>
        <div class="en-bars">
            @foreach ($dashboard['daily'] as $day)
                <div class="en-col" title="{{ $day['date'] }} · 成本 ¥{{ $fmt($day['cost'], 2) }} · 电力 {{ $fmt($day['electricity'], 0) }} kWh">
                    <div class="en-cost">¥{{ $fmt($day['cost'], 0) }}</div>
                    <div class="en-bar" style="height: {{ max(3, round($day['cost'] / $maxCost * 115)) }}px"></div>
                    <div class="en-date">{{ $day['label'] }}</div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="mes-card">
        <div style="font-weight:600; margin-bottom:12px">能耗表计 <span style="font-size:12px;color:#8593a8;font-weight:400">（本月配额按自然月累计；≥90% 预警，≥100% 超配额）</span></div>
        <div style="overflow:auto">
            <table class="mes-table" style="min-width:1020px">
                <thead>
                <tr>
                    <th>表计 / 类型</th>
                    <th>工作中心</th>
                    <th class="num">最新累计</th>
                    <th class="num">今日</th>
                    <th class="num">近 {{ $days }} 日</th>
                    <th>本月 / 配额</th>
                    <th class="num">单价</th>
                    <th>状态</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($dashboard['rows'] as $row)
                    <tr>
                        <td>
                            <div style="font-weight:600">{{ $row['code'] }}</div>
                            <div style="font-size:11px;color:#8593a8">{{ $row['name'] }} · {{ $row['type_label'] }}</div>
                        </td>
                        <td style="font-size:12px;color:#6b7a90">{{ $row['work_center'] ?? '—' }}</td>
                        <td class="num">
                            {{ $row['latest_value'] === null ? '—' : $fmt($row['latest_value'], 2) }}
                            <div style="font-size:11px;color:#a8b3c1">{{ $row['latest_at']?->format('m-d H:i') ?? '无读数' }}</div>
                        </td>
                        <td class="num">{{ $fmt($row['today_consumption'], 1) }} <small style="color:#8593a8">{{ $unitText($row['unit']) }}</small></td>
                        <td class="num">{{ $fmt($row['period_consumption'], 1) }}</td>
                        <td>
                            <div class="en-quota">
                                <div style="display:flex;justify-content:space-between;font-size:12px">
                                    <span>{{ $fmt($row['month_consumption'], 0) }}</span>
                                    <span style="color:#8593a8">{{ $row['quota'] === null ? '不考核' : $fmt($row['quota'], 0) }}</span>
                                </div>
                                @if ($row['quota_pct'] !== null)
                                    <div class="bar"><span class="{{ $row['quota_status'] }}" style="width: {{ min(100, max(0, $row['quota_pct'])) }}%"></span></div>
                                    <div style="font-size:11px;color:#8593a8;margin-top:2px">{{ $fmt($row['quota_pct'], 0) }}%</div>
                                @endif
                            </div>
                        </td>
                        <td class="num">¥{{ $fmt($row['rate'], 2) }}<span style="font-size:11px;color:#8593a8">/{{ $unitText($row['unit']) }}</span></td>
                        <td>
                            @if (! $row['is_active'])
                                <span class="en-badge off">停用</span>
                            @elseif ($row['quota_status'] === 'over')
                                <span class="en-badge over">超配额</span>
                            @elseif ($row['quota_status'] === 'near')
                                <span class="en-badge near">接近配额</span>
                            @else
                                <span class="en-badge ok">正常</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="mes-empty">当前组织视角下没有能耗表计。</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div style="font-size:12px;color:#8593a8;margin-top:10px;line-height:1.8">
            区间消费 = 当前累计读数 − 上一条累计读数；网关断点重传时按 external_ref 去重。单位电耗只统计电力，不把水/气折算进分母。
        </div>
    </div>

    <div class="mes-card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px">
            <div>
                <div style="font-weight:600">车间环境点位</div>
                <div style="font-size:12px;color:#8593a8">温度 / 湿度 / 粒子数（洁净度）；状态按各区域阈值实时判定</div>
            </div>
            <div style="font-size:12px;color:#8593a8">
                平均 {{ $fmt($environment['stats']['avg_temp'], 1) }}℃ / {{ $fmt($environment['stats']['avg_humidity'], 1) }}%RH
            </div>
        </div>
        <div class="env-grid">
            @forelse ($environment['rows'] as $sensor)
                <div class="env-card {{ $sensor['latest']['status'] ?? '' }}">
                    <div class="top">
                        <div>
                            <div class="zone">{{ $sensor['zone'] }}</div>
                            <div class="code">{{ $sensor['code'] }} · {{ $sensor['work_center'] ?? '未绑定' }}</div>
                        </div>
                        @if (! $sensor['is_active'])
                            <span class="en-badge off">停用</span>
                        @elseif ($sensor['latest'] === null)
                            <span class="en-badge off">无读数</span>
                        @elseif ($sensor['latest']['status'] === 'alarm')
                            <span class="en-badge alarm">报警</span>
                        @elseif ($sensor['latest']['status'] === 'warning')
                            <span class="en-badge warning">预警</span>
                        @else
                            <span class="en-badge ok">正常</span>
                        @endif
                    </div>
                    <div class="env-metrics">
                        <div class="env-m">
                            <div class="l">温度</div>
                            <div class="v">{{ $sensor['latest'] ? $fmt($sensor['latest']['temperature'], 1) : '—' }}<small>℃</small></div>
                        </div>
                        <div class="env-m">
                            <div class="l">湿度</div>
                            <div class="v">{{ $sensor['latest'] ? $fmt($sensor['latest']['humidity'], 1) : '—' }}<small>%</small></div>
                        </div>
                        <div class="env-m">
                            <div class="l">粒子数</div>
                            <div class="v">{{ $sensor['latest'] && $sensor['latest']['particle_count'] !== null ? number_format($sensor['latest']['particle_count']) : '—' }}</div>
                        </div>
                    </div>
                    <div class="th">
                        阈值：{{ $fmt($sensor['temp_min'], 0) }}–{{ $fmt($sensor['temp_max'], 0) }}℃ / {{ $fmt($sensor['humidity_min'], 0) }}–{{ $fmt($sensor['humidity_max'], 0) }}%RH
                        @if ($sensor['particle_limit'] !== null)
                            · 粒子 ≤ {{ number_format($sensor['particle_limit']) }}
                        @endif
                        <br>
                        近 24h：温度 {{ $sensor['temp_range'] ? $fmt($sensor['temp_range'][0], 1).'–'.$fmt($sensor['temp_range'][1], 1).'℃' : '无' }}
                        · 湿度 {{ $sensor['humidity_range'] ? $fmt($sensor['humidity_range'][0], 0).'–'.$fmt($sensor['humidity_range'][1], 0).'%' : '无' }}
                        @if ($sensor['abnormal_24h'] > 0)
                            · <span style="color:#c92a2a">异常 {{ $sensor['abnormal_24h'] }} 条</span>
                        @endif
                    </div>
                </div>
            @empty
                <div class="mes-empty" style="grid-column:1/-1">当前组织视角下没有环境传感器。</div>
            @endforelse
        </div>
    </div>

    @if ($canManage)
        <div class="en-forms">
            <div class="mes-card">
                <div style="font-weight:600;margin-bottom:4px">手工补录能耗读数</div>
                <div style="font-size:12px;color:#8593a8;margin-bottom:12px">填表计累计读数，系统自动计算与上一条的差值。</div>
                <form method="post" action="{{ route('mes.energy.readings.store') }}">
                    @csrf
                    <div class="mb-2">
                        <label class="form-label">能耗表</label>
                        <select name="meter_code" class="form-select form-select-sm" required>
                            @foreach ($dashboard['rows'] as $row)
                                <option value="{{ $row['code'] }}" @selected(old('meter_code') === $row['code'])>{{ $row['code'] }} · {{ $row['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">累计读数</label>
                        <input type="number" step="0.001" min="0" name="reading_value" value="{{ old('reading_value') }}" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">读数时间（UTC）</label>
                        <input type="datetime-local" name="reading_at" value="{{ old('reading_at', now()->format('Y-m-d\TH:i')) }}" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">备注</label>
                        <input name="note" value="{{ old('note') }}" maxlength="200" class="form-control form-control-sm" placeholder="换表、校验、补录原因">
                    </div>
                    <button class="btn btn-sm btn-primary">保存能耗读数</button>
                </form>
            </div>

            <div class="mes-card">
                <div style="font-weight:600;margin-bottom:4px">手工补录环境读数</div>
                <div style="font-size:12px;color:#8593a8;margin-bottom:12px">温度/湿度必填，粒子数按点位是否采集洁净度选填。</div>
                <form method="post" action="{{ route('mes.energy.environment.store') }}">
                    @csrf
                    <div class="mb-2">
                        <label class="form-label">环境点位</label>
                        <select name="sensor_code" class="form-select form-select-sm" required>
                            @foreach ($environment['rows'] as $sensor)
                                <option value="{{ $sensor['code'] }}" @selected(old('sensor_code') === $sensor['code'])>{{ $sensor['zone'] }} · {{ $sensor['code'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="d-flex gap-2 mb-2">
                        <div style="flex:1">
                            <label class="form-label">温度 ℃</label>
                            <input type="number" step="0.1" min="-40" max="80" name="temperature" value="{{ old('temperature') }}" class="form-control form-control-sm" required>
                        </div>
                        <div style="flex:1">
                            <label class="form-label">湿度 %</label>
                            <input type="number" step="0.1" min="0" max="100" name="humidity" value="{{ old('humidity') }}" class="form-control form-control-sm" required>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">粒子数（选填）</label>
                        <input type="number" min="0" name="particle_count" value="{{ old('particle_count') }}" class="form-control form-control-sm">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">读数时间（UTC）</label>
                        <input type="datetime-local" name="reading_at" value="{{ old('reading_at', now()->format('Y-m-d\TH:i')) }}" class="form-control form-control-sm" required>
                    </div>
                    <button class="btn btn-sm btn-primary">保存环境读数</button>
                </form>
            </div>
        </div>
        @if ($errors->any())
            <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
        @endif
    @endif
@endsection
