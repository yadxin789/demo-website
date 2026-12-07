@extends('mes::layouts.app')

@section('title', $title)
@section('sub', $sub)

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/mes/workbench-role.css') }}?v=20261207b">
@endpush

@section('content')
    @php
        $meta = $insights['meta'] ?? [];
        $trend = $insights['trend'] ?? ['labels' => [], 'series' => [], 'unit' => '单', 'summary' => '暂无趋势数据'];
        $breakdown = $insights['breakdown'] ?? ['items' => [], 'total' => 0, 'unit' => '单', 'note' => ''];
        $actions = $insights['actions'] ?? [];
        $table = $insights['table'] ?? null;
        $hasTrend = ! empty($trend['series']);
        $statusLabels = [
            'draft' => '草稿', 'released' => '已下达', 'in_progress' => '生产中',
            'completed' => '已完工', 'closed' => '已关闭', 'cancelled' => '已取消',
        ];
    @endphp

    <div class="rw-page">
        <div class="rw-header">
            <div class="rw-header-main">
                <div class="rw-eyebrow">{{ $meta['eyebrow'] ?? '岗位工作台' }}</div>
                <h1>{{ $meta['headline'] ?? $title }}</h1>
                <p>{{ $meta['note'] ?? $sub }}</p>
            </div>
            <div class="rw-header-side">
                <div class="rw-header-meta">
                    <span><i class="fa-solid fa-user-tie"></i>{{ $primaryRole ?? '未设置主角色' }}</span>
                    <span><i class="fa-solid fa-sitemap"></i>{{ $scopeLabel }}</span>
                    <span><i class="fa-regular fa-clock"></i>数据截止 {{ $insights['asOf'] ?? now()->format('Y-m-d H:i') }}</span>
                </div>
                <div class="rw-role-chips">
                    @foreach ($roles as $role)
                        <span>{{ $role }}</span>
                    @endforeach
                    <a class="rw-overview-link" href="{{ route('mes.dashboard', ['stay' => 1]) }}">
                        <i class="fa-solid fa-table-columns"></i> 车间总览
                    </a>
                </div>
            </div>
        </div>

        <div class="rw-kpi-grid">
            @foreach ($cards as $card)
                <a class="rw-kpi rw-kpi--{{ $card['tone'] }} text-decoration-none" href="{{ route($card['route']) }}">
                    <div class="rw-kpi-top">
                        <span class="rw-kpi-label">{{ $card['label'] }}</span>
                        <span class="rw-kpi-icon"><i class="fa-solid {{ $card['icon'] }}"></i></span>
                    </div>
                    <div class="rw-kpi-value">{{ $card['value'] }}</div>
                    <div class="rw-kpi-foot">点击进入处理清单 <i class="fa-solid fa-arrow-right"></i></div>
                </a>
            @endforeach
        </div>

        <div class="rw-grid">
            <div class="rw-card rw-card--trend">
                <div class="rw-card-head">
                    <div>
                        <h2>{{ $meta['trendTitle'] ?? '近 14 天趋势' }}</h2>
                        <p>{{ $meta['trendSub'] ?? '按岗位相关业务日期统计。' }}</p>
                    </div>
                    <div class="rw-head-note">{{ $trend['summary'] ?? '' }}</div>
                </div>
                <div class="rw-chart-wrap">
                    @if ($hasTrend)
                        <canvas id="roleTrend" aria-label="{{ $meta['trendTitle'] ?? '岗位趋势' }}"></canvas>
                    @else
                        <div class="rw-empty"><i class="fa-regular fa-chart-bar"></i><span>当前范围内暂无趋势数据</span></div>
                    @endif
                </div>
                <div class="rw-chart-foot">
                    <span>单位：{{ $trend['unit'] ?? '单' }}</span>
                    <span class="rw-foot-muted">数据按账号数据范围与组织视角过滤</span>
                </div>
            </div>

            <div class="rw-card rw-actions">
                <div class="rw-card-head">
                    <div>
                        <h2>今日行动</h2>
                        <p>{{ $meta['actionSub'] ?? '按优先级排序。' }}</p>
                    </div>
                    <div class="rw-head-note">{{ count($actions) }} 条</div>
                </div>
                <div class="rw-action-list">
                    @forelse ($actions as $action)
                        <a class="rw-action rw-action--{{ $action['tone'] }}" href="{{ $action['url'] }}">
                            <span class="rw-action-icon"><i class="fa-solid {{ $action['icon'] }}"></i></span>
                            <span class="rw-action-body">
                                <b>{{ $action['title'] }}</b>
                                <small>{{ $action['meta'] }}</small>
                            </span>
                            @if (! empty($action['badge']))
                                <span class="rw-action-badge">{{ $action['badge'] }}</span>
                            @else
                                <i class="fa-solid fa-chevron-right rw-action-arrow"></i>
                            @endif
                        </a>
                    @empty
                        <div class="rw-empty rw-empty--small"><i class="fa-regular fa-circle-check"></i><span>当前没有紧急事项</span></div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="rw-grid rw-grid--even">
            <div class="rw-card">
                <div class="rw-card-head">
                    <div>
                        <h2>{{ $meta['breakdownTitle'] ?? '结构分布' }}</h2>
                        <p>{{ $meta['breakdownSub'] ?? '当前业务状态分布。' }}</p>
                    </div>
                    <div class="rw-head-note">合计 {{ rtrim(rtrim(number_format((float) ($breakdown['total'] ?? 0), 2, '.', ''), '0'), '.') }} {{ $breakdown['unit'] ?? '' }}</div>
                </div>
                <div class="rw-bars">
                    @forelse ($breakdown['items'] ?? [] as $item)
                        <div class="rw-bar-row">
                            <div class="rw-bar-label">
                                <span>{{ $item['label'] }}</span>
                                <b>{{ rtrim(rtrim(number_format((float) ($item['value'] ?? 0), 2, '.', ''), '0'), '.') }} {{ $breakdown['unit'] ?? '' }}</b>
                            </div>
                            <div class="rw-bar-track">
                                <span class="rw-bar-fill rw-bar-fill--{{ $item['tone'] ?? 'primary' }}" style="width: {{ max(2, (float) ($item['percent'] ?? 0)) }}%"></span>
                            </div>
                            @if (! empty($item['hint']))
                                <div class="rw-bar-hint">{{ $item['hint'] }}</div>
                            @endif
                        </div>
                    @empty
                        <div class="rw-empty rw-empty--small"><i class="fa-regular fa-chart-pie"></i><span>当前范围内暂无结构数据</span></div>
                    @endforelse
                </div>
                @if (! empty($breakdown['note']))
                    <div class="rw-card-foot">{{ $breakdown['note'] }}</div>
                @endif
            </div>

            <div class="rw-card rw-notes">
                <div class="rw-card-head">
                    <div>
                        <h2>这张图怎么看</h2>
                        <p>把指标翻译成当天动作，而不是只看数字。</p>
                    </div>
                </div>
                <ul>
                    @foreach ($meta['notes'] ?? [] as $note)
                        <li><i class="fa-solid fa-circle-check"></i><span>{{ $note }}</span></li>
                    @endforeach
                </ul>
                <div class="rw-note-tip">
                    <i class="fa-solid fa-lightbulb"></i>
                    <span>先处理红色行动，再看趋势是否回落；图表用于判断方向，清单用于闭环。</span>
                </div>
            </div>
        </div>

        <div class="rw-card rw-table-card">
            @if ($table)
                @php $columns = $table['columns'] ?? []; @endphp
                <div class="rw-card-head">
                    <div>
                        <h2>{{ $table['title'] }}</h2>
                        <p>{{ $table['subtitle'] }}</p>
                    </div>
                    <a class="rw-head-link" href="{{ $table['link'] }}">{{ $table['link_label'] ?? '查看全部' }} <i class="fa-solid fa-arrow-right"></i></a>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                        <tr>
                            @foreach ($columns as $column)
                                <th>{{ $column['label'] }}</th>
                            @endforeach
                        </tr>
                        </thead>
                        <tbody>
                        @forelse ($table['rows'] as $row)
                            <tr>
                                @foreach ($columns as $column)
                                    @php
                                        $key = $column['key'];
                                        $type = $column['type'] ?? 'text';
                                        $value = $row[$key] ?? '—';
                                    @endphp
                                    <td>
                                        @if ($type === 'link')
                                            <a class="rw-order-link" href="{{ $row[$key.'_url'] ?? '#' }}">{{ $value }}</a>
                                        @elseif ($type === 'badge')
                                            <span class="rw-status rw-status--{{ $row[$key.'_tone'] ?? 'secondary' }}">{{ $value }}</span>
                                        @else
                                            {{ $value }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($columns) }}" class="text-center text-muted py-4">当前数据范围内没有需要处理的记录。</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            @else
                <div class="rw-card-head">
                    <div>
                        <h2>{{ $insights['table_title'] ?? '我的工单' }}</h2>
                        <p>最多显示当前数据范围内最需要关注的 8 张工单。</p>
                    </div>
                    <a class="rw-head-link" href="{{ route('mes.work-orders.index') }}">全部工单 <i class="fa-solid fa-arrow-right"></i></a>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                        <tr>
                            <th>工单</th>
                            <th>产品</th>
                            <th>状态</th>
                            <th>计划量</th>
                            <th>交期</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse ($orders as $order)
                            <tr>
                                <td><a class="rw-order-link" href="{{ route('mes.work-orders.show', $order) }}">{{ $order->order_no }}</a></td>
                                <td>{{ $order->product?->name ?? '—' }}</td>
                                <td><span class="rw-status rw-status--{{ $order->status }}">{{ $statusLabels[$order->status] ?? $order->status }}</span></td>
                                <td>{{ rtrim(rtrim(number_format((float) $order->plan_qty, 2, '.', ''), '0'), '.') }}</td>
                                <td>{{ $order->plan_end ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">当前数据范围内没有工单。</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/mes/vendor/chartjs/chart.umd.min.js') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const canvas = document.getElementById('roleTrend');
            if (!canvas || typeof Chart === 'undefined') {
                return;
            }

            const trend = @json($trend);
            const series = (trend.series || []).map(function (item) {
                return {
                    label: item.label,
                    data: item.data,
                    type: item.type || 'bar',
                    borderColor: item.color,
                    backgroundColor: item.type === 'line' ? item.color : item.color + '33',
                    borderWidth: 2,
                    borderRadius: 5,
                    maxBarThickness: 24,
                    tension: 0.35,
                    pointRadius: 2.5,
                    pointHoverRadius: 4,
                    fill: false
                };
            });

            new Chart(canvas.getContext('2d'), {
                type: 'bar',
                data: { labels: trend.labels || [], datasets: series },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: {
                            position: 'top',
                            align: 'end',
                            labels: { usePointStyle: true, boxWidth: 8, boxHeight: 8, padding: 14, color: '#5b6b82', font: { size: 11 } }
                        },
                        tooltip: {
                            backgroundColor: 'rgba(22,35,63,.92)',
                            padding: 10,
                            callbacks: {
                                label: function (ctx) {
                                    return ' ' + ctx.dataset.label + '：' + ctx.parsed.y + ' ' + (trend.unit || '');
                                }
                            }
                        }
                    },
                    scales: {
                        x: { grid: { display: false }, ticks: { color: '#8492a6', font: { size: 10 } } },
                        y: {
                            beginAtZero: true,
                            grid: { color: 'rgba(230,237,245,.8)' },
                            ticks: {
                                color: '#8492a6',
                                font: { size: 10 },
                                precision: 0,
                                callback: function (value) { return value + ' ' + (trend.unit || ''); }
                            }
                        }
                    }
                }
            });
        });
    </script>
@endpush
