<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/portal/favicon.svg') }}">
    <title>{{ config('portal.name') }} · 六套企业管理系统演示</title>
    <meta name="description" content="个人设计项目展示：制造 ERP、研发项目管理、线下网点SHOP管理系统、车间 MES、人事 HR、多平台电商统一管理系统，六套系统独立账号、独立数据库、独立界面。">

    <link rel="stylesheet" href="{{ asset('assets/erp/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/erp/css/all.min.css') }}">
    <script src="{{ asset('assets/erp/js/echarts.min.js') }}"></script>

    @php
        $systemCount = count($products);
        $featureTotal = collect($products)->sum(fn ($p) => count($p['features']));
        $accountCount = collect($products)->map(fn ($p) => $p['demo_account']['login'] ?? '')->filter()->unique()->count();
        $databaseCount = collect($products)->pluck('database')->filter()->unique()->count();
        $chartLabels = collect($products)->map(fn ($p) => $p['short'])->values();
        $chartCounts = collect($products)->map(fn ($p) => count($p['features']))->values();
        $chartColors = collect($products)->map(fn ($p) => $p['theme']['primary'])->values();
        $currentYear = now()->year;
    @endphp

    <style>
        :root {
            --primary-color: #667eea;
            --primary-dark: #5a6fd6;
            --secondary-color: #f093fb;
            --accent-color: #f5576c;
            --success-color: #52c41a;
            --warning-color: #faad14;
            --info-color: #1890ff;
            --bg-gradient-start: #667eea;
            --bg-gradient-end: #764ba2;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', 'Microsoft YaHei', Roboto, sans-serif;
            background-color: #f8fafc;
            min-height: 100vh;
            color: #1f2937;
        }

        /* 顶栏：半透明毛玻璃，滚动时始终贴顶 */
        .navbar {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            box-shadow: 0 2px 20px rgba(0, 0, 0, 0.08);
            padding: 12px 0;
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .navbar-brand {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--primary-color);
        }

        .nav-link {
            color: #374151;
            font-weight: 500;
            margin-left: 20px;
            transition: color 0.3s ease;
        }

        .nav-link:hover {
            color: var(--primary-color);
        }

        .hero-section {
            background: linear-gradient(135deg, var(--bg-gradient-start) 0%, var(--bg-gradient-end) 100%);
            color: white;
            padding: 80px 0 100px;
            clip-path: polygon(0 0, 100% 0, 100% 85%, 0 100%);
        }

        .hero-title {
            font-size: 2.5rem;
            font-weight: 600;
            margin-bottom: 16px;
            line-height: 1.4;
        }

        .hero-title em {
            font-style: normal;
            color: #ffe9a8;
        }

        .hero-subtitle {
            font-size: 1.1rem;
            opacity: 0.9;
            margin-bottom: 30px;
            line-height: 1.9;
        }

        .btn-primary-custom {
            background: white;
            color: var(--primary-color);
            border: none;
            padding: 12px 30px;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
        }

        .btn-primary-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.25);
            color: var(--primary-dark);
        }

        .btn-ghost {
            border: 1px solid rgba(255, 255, 255, 0.5);
            color: #fff;
            padding: 12px 30px;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .btn-ghost:hover {
            background: rgba(255, 255, 255, 0.12);
            color: #fff;
        }

        .hero-panel {
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.18);
            border-radius: 16px;
            padding: 28px;
            text-align: center;
        }

        .hero-panel .num {
            font-size: 2.75rem;
            font-weight: 700;
            line-height: 1.1;
        }

        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 24px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
            border: none;
            height: 100%;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 24px rgba(0, 0, 0, 0.1);
        }

        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 16px;
        }

        .stat-icon.systems { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .stat-icon.features { background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%); }
        .stat-icon.accounts { background: linear-gradient(135deg, #fc4a1a 0%, #f7b733 100%); }
        .stat-icon.databases { background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%); }

        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 4px;
        }

        .stat-label {
            font-size: 0.9rem;
            color: #6b7280;
        }

        .chart-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            border: none;
            height: 100%;
        }

        .chart-card .card-header {
            background: transparent;
            border-bottom: 1px solid #e5e7eb;
            padding: 20px 24px;
        }

        .chart-card .card-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 0;
        }

        .chart-card .card-body {
            padding: 24px;
        }

        .efficiency-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            border: 1px solid #e5e7eb;
            transition: all 0.3s ease;
            height: 100%;
        }

        .efficiency-card:hover {
            border-color: var(--primary-color);
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.15);
        }

        .efficiency-value {
            font-size: 1.75rem;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .efficiency-label {
            font-size: 0.875rem;
            color: #6b7280;
        }

        .suite-card {
            background: #fff;
            border-radius: 14px;
            padding: 26px;
            height: 100%;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            border-top: 4px solid var(--c);
            transition: all 0.3s ease;
            display: flex;
            flex-direction: column;
            text-decoration: none;
            color: inherit;
        }

        .suite-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 24px rgba(0, 0, 0, 0.1);
            color: inherit;
        }

        .suite-mark {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: var(--c);
            color: #fff;
            font-weight: 700;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
        }

        .suite-chip {
            font-size: 0.75rem;
            color: #6b7280;
            background: #f3f4f6;
            border-radius: 999px;
            padding: 4px 10px;
        }

        .suite-card h2 {
            font-size: 1.15rem;
            font-weight: 600;
            margin: 18px 0 8px;
        }

        .suite-tagline {
            font-size: 0.9rem;
            color: #6b7280;
            margin-bottom: 14px;
        }

        .suite-feats {
            list-style: none;
            padding: 0;
            margin: 0 0 18px;
            font-size: 0.875rem;
            color: #374151;
        }

        .suite-feats li {
            position: relative;
            padding-left: 18px;
            margin-bottom: 6px;
            line-height: 1.5;
        }

        .suite-feats li::before {
            content: '';
            position: absolute;
            left: 0;
            top: 8px;
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: var(--c);
        }

        .suite-foot {
            margin-top: auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.875rem;
            font-weight: 500;
            color: var(--c);
            border-top: 1px dashed #e5e7eb;
            padding-top: 14px;
        }

        .footer {
            background: #1f2937;
            color: #9ca3af;
            padding: 40px 0;
            margin-top: 60px;
        }

        .footer a {
            color: #9ca3af;
            text-decoration: none;
            transition: color 0.3s ease;
        }

        .footer a:hover {
            color: white;
        }

        @media (max-width: 768px) {
            .hero-title { font-size: 1.75rem; }
            .hero-section { padding: 56px 0 72px; clip-path: none; }
            .stat-card, .chart-card { margin-bottom: 16px; }
            .nav-link { margin-left: 0; }
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg">
        <div class="container">
            <a class="navbar-brand" href="{{ route('portal.home') }}">
                <i class="fa-solid fa-diagram-project me-2"></i>
                {{ config('portal.name') }}
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#portalNav" aria-controls="portalNav" aria-expanded="false" aria-label="展开导航">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="portalNav">
                <div class="navbar-nav ms-auto">
                    <a class="nav-link" href="#overview">统计概览</a>
                    <a class="nav-link" href="#charts">数据图表</a>
                    <a class="nav-link" href="#suite">六套系统</a>
                    <a class="nav-link" href="{{ route('portal.about') }}">关于与合规</a>
                </div>
            </div>
        </div>
    </nav>

    <section class="hero-section">
        <div class="container">
            <div class="row align-items-center g-4">
                <div class="col-lg-8">
                    <h1 class="hero-title">
                        六套企业管理系统<br><em>一个入口，全部点得动</em>
                    </h1>
                    <p class="hero-subtitle">
                        制造 ERP、研发项目管理、线下网点SHOP管理系统、车间 MES、人事 HR、多平台电商统一管理系统。
                        每套系统独立账号、独立数据库、独立界面 —— 登录后看到的是能真实操作的界面，不是截图。
                    </p>
                    <div class="d-flex flex-wrap gap-3">
                        <a href="#overview" class="btn btn-primary-custom">
                            <i class="fa-solid fa-chart-pie me-2"></i>查看数据
                        </a>
                        <a href="#suite" class="btn btn-ghost">先看六套系统</a>
                    </div>
                </div>
                <div class="col-lg-4 d-none d-lg-block">
                    <div class="hero-panel">
                        <div class="fs-1 mb-3"><i class="fa-solid fa-layer-group"></i></div>
                        <div class="num">{{ $featureTotal }}</div>
                        <p class="opacity-75 mb-0">条可点开的功能条目</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="overview" class="py-5 bg-body-tertiary">
        <div class="container">
            <div class="row mb-4">
                <div class="col-md-12 text-center">
                    <h2 class="h4 fw-bold">项目统计概览</h2>
                    <p class="text-muted mt-2 mb-0">六套系统各自独立部署、独立数据，一屏看清规模</p>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-md-3">
                    <div class="stat-card">
                        <div class="stat-icon systems">
                            <i class="fa-solid fa-cubes text-white fa-lg"></i>
                        </div>
                        <div class="stat-value text-primary">{{ $systemCount }}</div>
                        <div class="stat-label">套独立系统</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card">
                        <div class="stat-icon features">
                            <i class="fa-solid fa-list-check text-white fa-lg"></i>
                        </div>
                        <div class="stat-value text-success">{{ $featureTotal }}</div>
                        <div class="stat-label">条功能条目</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card">
                        <div class="stat-icon accounts">
                            <i class="fa-solid fa-user-group text-white fa-lg"></i>
                        </div>
                        <div class="stat-value text-warning">{{ $accountCount }}</div>
                        <div class="stat-label">个演示管理员账号</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card">
                        <div class="stat-icon databases">
                            <i class="fa-solid fa-database text-white fa-lg"></i>
                        </div>
                        <div class="stat-value text-info">{{ $databaseCount }}</div>
                        <div class="stat-label">个独立 SQLite 库</div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="charts" class="py-5 bg-white">
        <div class="container">
            <div class="row mb-4">
                <div class="col-md-12 text-center">
                    <h2 class="h4 fw-bold">能力分布</h2>
                    <p class="text-muted mt-2 mb-0">按系统统计可演示的功能条目，直观看出各系统的覆盖广度</p>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-lg-7">
                    <div class="chart-card">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fa-solid fa-chart-column me-2 text-primary"></i>各系统功能条目数
                            </h3>
                        </div>
                        <div class="card-body">
                            <div id="featureBarChart" style="height: 300px;"></div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="chart-card">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fa-solid fa-chart-pie me-2 text-primary"></i>功能条目占比
                            </h3>
                        </div>
                        <div class="card-body">
                            <div id="featurePieChart" style="height: 300px;"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row mt-4">
                <div class="col-md-12">
                    <div class="chart-card">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fa-solid fa-bolt me-2 text-primary"></i>架构特征
                            </h3>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <div class="efficiency-card">
                                        <div class="efficiency-value text-primary">{{ $systemCount }}</div>
                                        <div class="efficiency-label">套独立登录与账号体系</div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="efficiency-card">
                                        <div class="efficiency-value text-success">{{ $databaseCount }}</div>
                                        <div class="efficiency-label">个隔离的业务数据库</div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="efficiency-card">
                                        <div class="efficiency-value text-warning">{{ $featureTotal }}</div>
                                        <div class="efficiency-label">条可操作功能</div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="efficiency-card">
                                        <div class="efficiency-value text-info">1</div>
                                        <div class="efficiency-label">个统一访问入口</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="suite" class="py-5" style="background-color: #f8fafc;">
        <div class="container">
            <div class="row mb-4">
                <div class="col-md-12 text-center">
                    <h2 class="h4 fw-bold">六套系统</h2>
                    <p class="text-muted mt-2 mb-0">点开任一系统可查看对外介绍页，登录入口在各系统自己的页面上</p>
                </div>
            </div>

            <div class="row g-4">
                @foreach ($products as $code => $p)
                    <div class="col-md-6 col-lg-4">
                        <a class="suite-card" href="{{ route($code . '.preview') }}" style="--c: {{ $p['theme']['primary'] }}">
                            <div class="d-flex align-items-center justify-content-between">
                                <span class="suite-mark">{{ $p['short'] }}</span>
                                <span class="suite-chip">{{ $p['company'] }}</span>
                            </div>

                            <h2>{{ $p['label'] }}</h2>
                            <p class="suite-tagline">{{ $p['tagline'] }}</p>

                            <ul class="suite-feats">
                                @foreach (array_slice($p['features'], 0, 4) as $f)
                                    <li>{{ \Illuminate\Support\Str::before($f, '（') }}</li>
                                @endforeach
                            </ul>

                            <div class="suite-foot">
                                <span>查看项目介绍</span>
                                <span><i class="fa-solid fa-arrow-right"></i></span>
                            </div>
                        </a>
                    </div>
                @endforeach
            </div>

            <p class="text-center text-muted mt-4 mb-0" style="font-size: 0.9rem;">
                演示账号密码统一为 <b>123456</b>，六个系统的账号互不通用 —— 这正是它们各自独立的地方。
                站内数据全部为虚构演示数据，不涉及任何真实客户信息。
            </p>
        </div>
    </section>

    <footer class="footer">
        <div class="container">
            <div class="row align-items-center g-3">
                <div class="col-md-6">
                    <div class="d-flex flex-wrap gap-3">
                        <a href="#overview">统计概览</a>
                        <a href="#charts">能力分布</a>
                        <a href="#suite">六套系统</a>
                        <a href="{{ route('portal.about') }}">关于与合规</a>
                    </div>
                </div>
                <div class="col-md-6 text-md-end">
                    <p class="mb-0">
                        {{ config('portal.name') }} © {{ $currentYear }} · 作品展示 · 功能预览用途
                        @if (config('portal.icp')) · {{ config('portal.icp') }}@endif
                    </p>
                </div>
            </div>
        </div>
    </footer>

    <script src="{{ asset('assets/erp/js/bootstrap.bundle.min.js') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var labels = @json($chartLabels);
            var counts = @json($chartCounts);
            var colors = @json($chartColors);

            var barEl = document.getElementById('featureBarChart');
            if (barEl) {
                var barChart = echarts.init(barEl);
                barChart.setOption({
                    tooltip: {
                        trigger: 'axis',
                        backgroundColor: 'rgba(255, 255, 255, 0.95)',
                        borderColor: '#e5e7eb',
                        borderWidth: 1,
                        textStyle: { color: '#374151' },
                        formatter: function (params) {
                            return '<strong>' + params[0].axisValue + '</strong><br/>功能条目: <strong>' + params[0].value + '</strong>';
                        }
                    },
                    grid: { left: '3%', right: '4%', bottom: '3%', top: '10%', containLabel: true },
                    xAxis: {
                        type: 'category',
                        data: labels,
                        axisLine: { lineStyle: { color: '#e5e7eb' } },
                        axisLabel: { color: '#6b7280' }
                    },
                    yAxis: {
                        type: 'value',
                        minInterval: 1,
                        axisLine: { show: false },
                        axisTick: { show: false },
                        splitLine: { lineStyle: { color: '#f3f4f6' } },
                        axisLabel: { color: '#6b7280' }
                    },
                    series: [{
                        name: '功能条目',
                        type: 'bar',
                        data: counts,
                        barWidth: '50%',
                        itemStyle: {
                            color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [
                                { offset: 0, color: '#667eea' },
                                { offset: 1, color: '#764ba2' }
                            ]),
                            borderRadius: [6, 6, 0, 0]
                        },
                        emphasis: {
                            itemStyle: {
                                color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [
                                    { offset: 0, color: '#5a6fd6' },
                                    { offset: 1, color: '#6b42a0' }
                                ])
                            }
                        }
                    }]
                });
                window.addEventListener('resize', function () { barChart.resize(); });
            }

            var pieEl = document.getElementById('featurePieChart');
            if (pieEl) {
                var pieChart = echarts.init(pieEl);
                pieChart.setOption({
                    tooltip: {
                        trigger: 'item',
                        backgroundColor: 'rgba(255, 255, 255, 0.95)',
                        borderColor: '#e5e7eb',
                        borderWidth: 1,
                        textStyle: { color: '#374151' },
                        formatter: '{b}: {c} 条 ({d}%)'
                    },
                    legend: {
                        orient: 'horizontal',
                        bottom: 0,
                        itemGap: 12,
                        textStyle: { color: '#6b7280', fontSize: 11 }
                    },
                    series: [{
                        name: '功能条目',
                        type: 'pie',
                        radius: ['45%', '72%'],
                        center: ['50%', '45%'],
                        avoidLabelOverlap: true,
                        itemStyle: { borderRadius: 8, borderColor: '#fff', borderWidth: 3 },
                        label: { show: false },
                        emphasis: {
                            label: { show: true, fontSize: 14, fontWeight: 'bold', formatter: '{b}\n{d}%' }
                        },
                        data: labels.map(function (name, index) {
                            return { value: counts[index], name: name, itemStyle: { color: colors[index] } };
                        })
                    }]
                });
                window.addEventListener('resize', function () { pieChart.resize(); });
            }
        });
    </script>
</body>
</html>