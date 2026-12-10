<!doctype html>
<html lang="zh-CN">
<head>
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/portal/favicon.svg') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('portal.name') }} · 项目作品展示</title>
    <meta name="description" content="个人设计项目展示：制造 ERP、研发项目管理、线下网点SHOP管理系统、车间 MES、人事 HR、多平台电商统一管理系统。">
    <link rel="stylesheet" href="{{ asset('assets/portal/portal.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/shared/css/mock.css') }}">
    {{-- 移动端适配（S19）：抽屉式侧栏 + 表格横向滚动 --}}
    <link rel="stylesheet" href="{{ asset('assets/shared/css/responsive.css') }}">
    <script defer src="{{ asset('assets/shared/js/responsive.js') }}"></script>
</head>
<body class="p-home">
    <header class="p-header">
        <div class="p-wrap p-header-inner">
            <div class="p-brand">
                <span class="p-mark">D</span>
                <span class="p-logo">{{ config('portal.name') }}</span>
            </div>
        </div>
    </header>

    <main class="p-main">
        <section class="p-hero-band">
            <div class="p-wrap p-hero-grid">
                <div class="p-hero-copy">
                    <span class="p-eyebrow">DEMO SUITE · 六套系统</span>
                    <h1>六套企业管理系统<br><em>一个入口，全部点得动</em></h1>
                    <p class="p-hero-lead">
                        制造 ERP、研发项目管理、线下网点SHOP管理系统、车间 MES、人事 HR、多平台电商统一管理系统。
                        每套系统独立账号、独立数据库、独立界面 —— 登录后看到的是能真实操作的界面，不是截图。
                    </p>
                    <div class="p-stats">
                        <div><b>{{ count($products) }}</b><span>在线项目</span></div>
                        <div><b>0</b><span>预留席位</span></div>
                        <div><b>123456</b><span>统一演示密码</span></div>
                    </div>
                    <div class="p-hero-actions">
                        <a class="p-btn p-btn-light" href="#suite">先看六套系统</a>
                    </div>
                </div>
                <div class="p-hero-visual">
                    @include('shared::ui-mock', ['tone' => '#818CF8'])
                </div>
            </div>
            <span class="p-hero-curve" aria-hidden="true"></span>
        </section>

        <div class="p-wrap p-content">
        <div class="p-grid" id="suite">
            @foreach ($products as $code => $p)
                <a class="p-card" href="{{ route($code . '.preview') }}" style="--c: {{ $p['theme']['primary'] }}">
                    <div class="p-card-top">
                        <span class="p-mark p-mark-sm">{{ $p['short'] }}</span>
                        <span class="p-chip">{{ $p['company'] }}</span>
                    </div>

                    <h2>{{ $p['label'] }}</h2>
                    <p class="p-tagline">{{ $p['tagline'] }}</p>
                    @if (! empty($p['suited_short']))
                        <p class="p-suit"><span>适合</span>{{ $p['suited_short'] }}</p>
                    @endif

                    <ul class="p-feats">
                        @foreach (array_slice($p['features'], 0, 4) as $f)
                            <li>{{ \Illuminate\Support\Str::before($f, '（') }}</li>
                        @endforeach
                    </ul>

                    <div class="p-card-foot">
                        <span>查看项目介绍</span>
                        <span class="p-arrow">→</span>
                    </div>
                </a>
            @endforeach
        </div>

        <p class="p-footnote">
            演示账号密码统一为 <b>123456</b>，六个系统的账号互不通用 —— 这正是它们各自独立的地方。
            站内数据全部为虚构演示数据，不涉及任何真实客户信息。
        </p>
        </div>
    </main>

    <footer class="p-footer">
        <div class="p-wrap p-footer-inner">
            <span>作品展示 · 功能预览用途</span>
            <span>
                数据均为虚构 ·
                <a href="{{ route('portal.about') }}">关于与合规</a>
                @if (config('portal.icp')) · {{ config('portal.icp') }}@endif
            </span>
        </div>
    </footer>
</body>
</html>
