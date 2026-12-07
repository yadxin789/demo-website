@extends('mes::layouts.app')

@section('title', $title)
@section('sub', $sub)

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/mes/workbench-pm.css') }}?v=20261207">
@endpush

@section('content')
    @php
        $toneLabel = fn (string $tone) => match ($tone) {
            'success' => '达标',
            'warning' => '关注',
            'danger' => '需处理',
            default => '观察',
        };
        $trendMax = max(1, max($trend['plan'] ?: [0]), max($trend['actual'] ?: [0]));
        $downtimeTotal = (float) ($downtime['total'] ?? 0);
        $defectTotal = (float) ($defects['total'] ?? 0);
    @endphp

    <div class="pm-page">
        <div class="pm-header">
            <div>
                <div class="pm-eyebrow">生产经理 · 决策视图</div>
                <h1>今天先管交付，再管异常</h1>
                <p>左侧看结果和瓶颈，右侧直接处理交期风险、未关闭安灯和待生效 ECN。</p>
            </div>
            <div class="pm-header-meta">
                <span><i class="fa-solid fa-sitemap"></i>{{ $scopeLabel }}</span>
                <span><i class="fa-regular fa-clock"></i>数据截止 {{ $asOf }}</span>
                <span><i class="fa-solid fa-arrows-rotate"></i>{{ $primaryRole ?? 'production_manager' }}</span>
            </div>
        </div>

        <div class="pm-kpi-grid">
            @foreach ($kpis as $kpi)
                <div class="pm-kpi pm-kpi--{{ $kpi['tone'] }}">
                    <div class="pm-kpi-top">
                        <div class="pm-kpi-label">{{ $kpi['label'] }}</div>
                        <span class="pm-kpi-icon"><i class="fa-solid {{ $kpi['icon'] }}"></i></span>
                    </div>
                    <div class="pm-kpi-value">
                        {{ $kpi['value'] }}<small>{{ $kpi['unit'] }}</small>
                    </div>
                    <div class="pm-kpi-meta">{{ $kpi['meta'] }}</div>
                    <div class="pm-kpi-foot">
                        <span>{{ $kpi['target'] }}</span>
                        <span class="pm-kpi-status">{{ $toneLabel($kpi['tone']) }}</span>
                    </div>
                    @if (! empty($kpi['spark']))
                        <div class="pm-spark-wrap">
                            <canvas class="pm-spark" data-spark='@json($kpi['spark'])' aria-label="{{ $kpi['label'] }}趋势"></canvas>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="pm-grid">
            <div class="pm-card">
                <div class="pm-card-head">
                    <div>
                        <h2>近 14 天计划 vs 实际</h2>
                        <p>只统计已开工/已完工工单；计划按工单计划窗口日均分摊。</p>
                    </div>
                    <div class="pm-head-note">
                        峰值 {{ number_format($trendMax, 0) }} 件/日
                    </div>
                </div>
                <div class="pm-chart-wrap">
                    <canvas id="pmTrend" aria-label="近14天计划与实际产量"></canvas>
                </div>
                <div class="pm-chart-note">
                    <span><i class="pm-dot"></i>实际合格产出 <b>{{ number_format($trend['actual14'], 0) }}</b></span>
                    <span><i class="pm-dot pm-dot--amber"></i>计划产出 <b>{{ number_format($trend['plan14'], 0) }}</b></span>
                    <span>达成率 <b>{{ number_format($trend['attainment'], 1) }}%</b></span>
                </div>
            </div>

            <div class="pm-card pm-actions">
                <div class="pm-card-head">
                    <div>
                        <h2>今日行动</h2>
                        <p>按严重度和交期排序，最多显示 6 条。</p>
                    </div>
                    <div class="pm-head-note">{{ count($actions) }} 条</div>
                </div>
                <div class="pm-action-list">
                    @forelse ($actions as $action)
                        <a class="pm-action pm-action--{{ $action['tone'] }}" href="{{ $action['url'] }}">
                            <span class="pm-action-badge">{{ $action['badge'] }}</span>
                            <span class="pm-action-body">
                                <span class="pm-action-title">{{ $action['title'] }}</span>
                                <span class="pm-action-meta">{{ $action['meta'] }}</span>
                            </span>
                            <i class="fa-solid fa-chevron-right pm-action-arrow"></i>
                        </a>
                    @empty
                        <div class="pm-action-empty"><i class="fa-regular fa-circle-check me-2"></i>当前没有需要立即处理的异常。</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="pm-grid pm-grid--even">
            <div class="pm-card">
                <div class="pm-card-head">
                    <div>
                        <h2>停机原因 Pareto</h2>
                        <p>近 14 天设备停机分钟，按原因降序。</p>
                    </div>
                    <div class="pm-head-note">Top3 占 {{ number_format($downtime['top3'], 1) }}%</div>
                </div>
                @if (count($downtime['labels']) > 0)
                    <div class="pm-chart-wrap">
                        <canvas id="pmDowntime" aria-label="停机原因帕累托"></canvas>
                    </div>
                    <div class="pm-chart-note">
                        <span>合计 <b>{{ number_format($downtimeTotal, 0) }}</b> 分钟</span>
                        <span>累计线看前几类原因是否已覆盖大部分停机</span>
                    </div>
                @else
                    <div class="pm-empty">近 14 天没有停机记录。</div>
                @endif
            </div>

            <div class="pm-card">
                <div class="pm-card-head">
                    <div>
                        <h2>缺陷 Top5</h2>
                        <p>近 14 天不良数量；Top5 占全部不良 {{ number_format($defects['topShare'], 1) }}%。</p>
                    </div>
                    <div class="pm-head-note">合计 {{ number_format($defectTotal, 0) }} 件</div>
                </div>
                @if (count($defects['labels']) > 0)
                    @php($defectMax = max(1, max($defects['values'] ?: [0])))
                    <div class="pm-defect-list">
                        @foreach ($defects['labels'] as $i => $label)
                            <div class="pm-defect-row">
                                <div class="pm-defect-label" title="{{ $label }}">{{ $label }}</div>
                                <div class="pm-defect-track">
                                    <div class="pm-defect-fill" style="width: {{ min(100, $defects['values'][$i] / $defectMax * 100) }}%"></div>
                                </div>
                                <div class="pm-defect-value">{{ number_format($defects['values'][$i], 0) }}</div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="pm-empty">近 14 天没有不良记录。</div>
                @endif
                <div class="pm-section-foot">
                    <span>缺陷代码按数量合并，不区分工单。</span>
                    <a href="{{ route('mes.quality.defects.index') }}">查看不良记录 <i class="fa-solid fa-arrow-right ms-1"></i></a>
                </div>
            </div>
        </div>

        <div class="pm-card pm-table-card">
            <div class="pm-card-head">
                <div>
                    <h2>重点工单</h2>
                    <p>未完工、按交期最近排序；风险按逾期和 3 天内到期标记。</p>
                </div>
                <div class="pm-head-note">
                    <a href="{{ route('mes.work-orders.index') }}">全部工单 <i class="fa-solid fa-arrow-right ms-1"></i></a>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table pm-table align-middle">
                    <thead>
                    <tr>
                        <th>工单</th>
                        <th>产品</th>
                        <th>完成进度</th>
                        <th>交期</th>
                        <th>风险</th>
                        <th>状态</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($orders as $order)
                        <tr>
                            <td>
                                <a class="pm-order-no" href="{{ $order['url'] }}">{{ $order['order_no'] }}</a>
                                <div class="pm-order-product">{{ $order['done_qty'] }} / {{ $order['plan_qty'] }}</div>
                            </td>
                            <td><div class="pm-order-product" title="{{ $order['product'] }}">{{ $order['product'] }}</div></td>
                            <td>
                                <div class="pm-progress">
                                    <div class="pm-progress-track">
                                        <div class="pm-progress-fill" style="width: {{ $order['progress'] }}%"></div>
                                    </div>
                                    <span class="pm-progress-text">{{ $order['progress'] }}%</span>
                                </div>
                            </td>
                            <td>{{ $order['plan_end'] }}</td>
                            <td><span class="pm-pill pm-pill--{{ $order['risk_tone'] }}">{{ $order['risk'] }}</span></td>
                            <td><span class="pm-pill pm-pill--info">{{ $order['status_label'] }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="pm-empty">当前数据范围内没有未完工工单。</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/mes/vendor/chartjs/chart.umd.min.js') }}"></script>
    <script>
        (() => {
            const trend = @json($trend);
            const downtime = @json($downtime);
            const defect = @json($defects);
            const ink = '#16233f';
            const muted = '#6b7a90';
            const line = '#e6edf5';

            Chart.defaults.font.family = '"Segoe UI", "Microsoft YaHei", sans-serif';
            Chart.defaults.color = muted;
            Chart.defaults.plugins.legend.labels.usePointStyle = true;
            Chart.defaults.plugins.legend.labels.boxWidth = 7;
            Chart.defaults.plugins.legend.labels.padding = 14;

            const tooltip = {
                backgroundColor: 'rgba(22,35,63,.94)',
                titleColor: '#fff',
                bodyColor: '#e8eef8',
                padding: 10,
                cornerRadius: 8,
                displayColors: false,
            };

            const trendCanvas = document.getElementById('pmTrend');
            if (trendCanvas) {
                new Chart(trendCanvas, {
                    type: 'bar',
                    data: {
                        labels: trend.labels,
                        datasets: [
                            {
                                type: 'bar',
                                label: '实际合格产出',
                                data: trend.actual,
                                backgroundColor: 'rgba(37,99,235,.78)',
                                borderRadius: 5,
                                maxBarThickness: 18,
                                order: 2,
                            },
                            {
                                type: 'line',
                                label: '计划产出',
                                data: trend.plan,
                                borderColor: '#f59e0b',
                                backgroundColor: 'rgba(245,158,11,.10)',
                                borderWidth: 2,
                                borderDash: [6, 4],
                                pointRadius: 2,
                                pointHoverRadius: 4,
                                tension: .32,
                                fill: false,
                                order: 1,
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: { legend: { position: 'top', align: 'end' }, tooltip },
                        scales: {
                            x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true } },
                            y: {
                                beginAtZero: true,
                                grid: { color: line, drawBorder: false },
                                ticks: { callback: (v) => Number(v).toLocaleString() },
                            },
                        },
                    },
                });
            }

            const downtimeCanvas = document.getElementById('pmDowntime');
            if (downtimeCanvas && downtime.labels.length) {
                new Chart(downtimeCanvas, {
                    type: 'bar',
                    data: {
                        labels: downtime.labels,
                        datasets: [
                            {
                                type: 'bar',
                                label: '停机分钟',
                                data: downtime.values,
                                backgroundColor: 'rgba(239,68,68,.72)',
                                borderRadius: 5,
                                maxBarThickness: 34,
                                yAxisID: 'y',
                                order: 2,
                            },
                            {
                                type: 'line',
                                label: '累计占比',
                                data: downtime.cumulative,
                                borderColor: '#64748b',
                                borderWidth: 2,
                                pointRadius: 3,
                                pointBackgroundColor: '#64748b',
                                tension: .28,
                                yAxisID: 'y1',
                                order: 1,
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: { legend: { position: 'top', align: 'end' }, tooltip },
                        scales: {
                            x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: false } },
                            y: {
                                beginAtZero: true,
                                grid: { color: line, drawBorder: false },
                                ticks: { callback: (v) => `${Number(v).toLocaleString()} 分` },
                            },
                            y1: {
                                beginAtZero: true,
                                max: 100,
                                position: 'right',
                                grid: { drawOnChartArea: false },
                                ticks: { callback: (v) => `${v}%` },
                            },
                        },
                    },
                });
            }

            document.querySelectorAll('.pm-spark').forEach((canvas) => {
                let values = [];
                try { values = JSON.parse(canvas.dataset.spark || '[]'); } catch (e) { values = []; }
                if (!values.length) return;
                new Chart(canvas, {
                    type: 'line',
                    data: {
                        labels: values.map((_, i) => i + 1),
                        datasets: [{
                            data: values,
                            borderColor: '#2563eb',
                            borderWidth: 1.6,
                            pointRadius: 0,
                            tension: .35,
                            fill: false,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: false,
                        plugins: { legend: { display: false }, tooltip: { enabled: false } },
                        scales: { x: { display: false }, y: { display: false } },
                    },
                });
            });
        })();
    </script>
@endpush
