<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ config('products.products.ec.label') }} - {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset(config('ec.assets.favicon')) }}">
    <link rel="stylesheet" href="{{ asset('assets/ec/vendor/bootstrap/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/ec/vendor/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset(config('ec.assets.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/shared/css/shell.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/shared/css/responsive.css') }}">
    <script defer src="{{ asset('assets/shared/js/responsive.js') }}"></script>
    @stack('styles')
</head>
<body class="ec-shell">
<div class="ec-layout">
    <aside class="ec-sidebar" id="ecSidebar">
        <div class="ec-brand">
            <i class="fa-solid fa-store"></i>
            <div>
                <div class="ec-brand-name">{{ config('products.products.ec.short') }}</div>
                <div class="ec-brand-sub">{{ config('products.products.ec.label') }}</div>
            </div>
        </div>
        @php
            $user = auth('ec')->user();
            $menu = [
                ['perm' => 'dashboard.view', 'route' => 'ec.dashboard', 'icon' => 'fa-gauge-high', 'label' => '工作台'],
                ['perm' => 'platform.view', 'route' => 'ec.platform.index', 'icon' => 'fa-building', 'label' => '平台档案'],
                ['perm' => 'platform.manage', 'route' => 'ec.platform.guides', 'icon' => 'fa-link', 'label' => '平台链接引导'],
                ['perm' => 'shop.view', 'route' => 'ec.shop.index', 'icon' => 'fa-store', 'label' => '店铺管理'],
                ['perm' => 'product.view', 'route' => 'ec.product.index', 'icon' => 'fa-box', 'label' => '商品中心'],
                ['perm' => 'order.view', 'route' => 'ec.order.index', 'icon' => 'fa-cart-shopping', 'label' => '订单履约'],
                ['perm' => 'aftersale.view', 'route' => 'ec.aftersale.index', 'icon' => 'fa-headset', 'label' => '售后中心'],
                ['perm' => 'inventory.view', 'route' => 'ec.inventory.index', 'icon' => 'fa-warehouse', 'label' => '库存仓储'],
                ['perm' => 'customer.view', 'route' => 'ec.customer.index', 'icon' => 'fa-users', 'label' => '客户管理'],
                ['perm' => 'finance.view', 'route' => 'ec.finance.transactions', 'icon' => 'fa-money-bill-wave', 'label' => '财务台账'],
                ['perm' => 'report.view', 'route' => 'ec.report.sales', 'icon' => 'fa-chart-line', 'label' => '经营报表'],
                ['perm' => 'integration.view', 'route' => 'ec.integration.index', 'icon' => 'fa-plug', 'label' => '集成同步'],
                ['perm' => 'system.user.manage', 'route' => 'ec.console.users', 'icon' => 'fa-users', 'label' => '账号管理'],
                ['perm' => 'system.department.manage', 'route' => 'ec.console.departments', 'icon' => 'fa-sitemap', 'label' => '部门管理'],
                ['perm' => 'system.position.manage', 'route' => 'ec.console.positions', 'icon' => 'fa-id-badge', 'label' => '岗位管理'],
                ['perm' => 'system.role.manage', 'route' => 'ec.console.roles', 'icon' => 'fa-user-shield', 'label' => '角色权限'],
                ['perm' => 'system.audit.view', 'route' => 'ec.console.ops', 'icon' => 'fa-file-lines', 'label' => '操作审计'],
                ['perm' => 'system.parameter.manage', 'route' => 'ec.console.settings', 'icon' => 'fa-sliders', 'label' => '参数设置'],
            ];
        @endphp
        <nav class="ec-nav">
            @foreach ($menu as $item)
                @if ($user && $user->hasEcPermission($item['perm']))
                    <a class="ec-nav-link" href="{{ isset($item['url']) ? $item['url'] : route($item['route']) }}">
                        <i class="fa-solid {{ $item['icon'] }}"></i><span>{{ $item['label'] }}</span>
                    </a>
                @endif
            @endforeach
            <a class="ec-nav-link" href="{{ route('ec.notifications') }}"><i class="fa-solid fa-bell"></i><span>消息通知</span></a>
            <a class="ec-nav-link" href="{{ route('ec.profile') }}"><i class="fa-solid fa-user"></i><span>个人资料</span></a>
        </nav>
    </aside>

    <main class="ec-main">
        <header class="ec-topbar">
            <button class="ec-sidebar-toggle" id="ecSidebarToggle"><i class="fa-solid fa-bars"></i></button>
            <div class="ec-topbar-title">{{ config('products.products.ec.tagline') }}</div>
            <div class="dropdown ec-user-menu">
                <button class="ec-user-toggle dropdown-toggle d-flex align-items-center gap-2"
                        type="button" id="ecUserMenu" data-bs-toggle="dropdown"
                        aria-expanded="false" aria-label="用户中心">
                    <span class="ec-avatar">{{ mb_substr($user?->name ?? '?', 0, 1) }}</span>
                    <span class="user-meta d-none d-sm-flex flex-column text-start">
                        <span class="user-name">{{ $user?->name ?? '未登录' }}</span>
                        <span class="user-role small text-muted">{{ $user?->roleLabel() ?? '' }}</span>
                    </span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="ecUserMenu">
                    <li>
                        <a class="dropdown-item" href="{{ route('ec.profile') }}">
                            <i class="fa-solid fa-user me-2"></i>个人资料
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item" href="{{ route('ec.notifications') }}">
                            <i class="fa-solid fa-bell me-2"></i>消息通知
                        </a>
                    </li>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <form method="POST" action="{{ route('ec.logout') }}" onsubmit="return confirm('确定退出登录？')">
                            @csrf
                            <button type="submit" class="dropdown-item">
                                <i class="fa-solid fa-right-from-bracket me-2"></i>退出登录
                            </button>
                        </form>
                    </li>
                </ul>
            </div>
        </header>

        <section class="ec-content">
            @if (session('status'))
                <div class="alert alert-success">{{ session('status') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert-warning">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger">{{ $errors->first() }}</div>
            @endif
            @yield('content')
        </section>
    </main>
</div>
<script src="{{ asset('assets/ec/vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset(config('ec.assets.js')) }}"></script>
@stack('scripts')
</body>
</html>
