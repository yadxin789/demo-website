<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', '仪表盘') · {{ config('products.products.ec.label') }}</title>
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
@php
    $user = auth('ec')->user();
    $unread = \App\Modules\Ec\Http\Controllers\NotificationController::unreadCount();
    $menu = [
        ['perm' => 'dashboard.view', 'route' => 'ec.dashboard', 'icon' => 'fa-gauge-high', 'label' => '仪表盘'],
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
    ];
    $consoleMenu = [
        ['perm' => 'system.user.manage', 'route' => 'ec.console.users', 'icon' => 'fa-user-gear', 'label' => '用户管理'],
        ['perm' => 'system.department.manage', 'route' => 'ec.console.departments', 'icon' => 'fa-sitemap', 'label' => '部门管理'],
        ['perm' => 'system.position.manage', 'route' => 'ec.console.positions', 'icon' => 'fa-id-badge', 'label' => '岗位管理'],
        ['perm' => 'system.role.manage', 'route' => 'ec.console.roles', 'icon' => 'fa-user-shield', 'label' => '角色权限'],
        ['perm' => 'system.audit.view', 'route' => 'ec.console.ops', 'icon' => 'fa-file-lines', 'label' => '操作审计'],
        ['perm' => 'system.parameter.manage', 'route' => 'ec.console.settings', 'icon' => 'fa-sliders', 'label' => '参数设置'],
    ];
@endphp
<div class="ec-layout">
    <aside class="ec-sidebar" id="ecSidebar">
        <div class="ec-brand">
            <i class="fa-solid fa-store"></i>
            <div>
                <div class="ec-brand-name">{{ config('products.products.ec.short') }}</div>
                <div class="ec-brand-sub">{{ config('products.products.ec.label') }}</div>
            </div>
        </div>
        <nav class="ec-nav">
            <div class="ec-nav-group">协同</div>
            <a class="ec-nav-link {{ request()->routeIs('ec.notifications*') ? 'active' : '' }}" href="{{ route('ec.notifications') }}">
                <i class="fa-solid fa-bell"></i>
                <span>消息通知</span>
                @if ($unread > 0)
                    <span class="ec-nav-badge">{{ $unread > 99 ? '99+' : $unread }}</span>
                @endif
            </a>
            <a class="ec-nav-link {{ request()->routeIs('ec.chat*') ? 'active' : '' }}" href="{{ route('ec.chat') }}">
                <i class="fa-solid fa-comments"></i><span>聊天室</span>
            </a>
            <a class="ec-nav-link {{ request()->routeIs('ec.ai*') ? 'active' : '' }}" href="{{ route('ec.ai') }}">
                <i class="fa-solid fa-robot"></i><span>AI 助手</span>
            </a>

            <div class="ec-nav-group">岗位工作区</div>
            @foreach ($menu as $item)
                @if ($user && $user->hasEcPermission($item['perm']))
                    <a class="ec-nav-link {{ request()->routeIs(str_replace('.index', '*', $item['route'])) ? 'active' : '' }}"
                       href="{{ route($item['route']) }}">
                        <i class="fa-solid {{ $item['icon'] }}"></i><span>{{ $item['label'] }}</span>
                    </a>
                @endif
            @endforeach

            @php
                $hasConsole = collect($consoleMenu)->contains(fn ($i) => $user && $user->hasEcPermission($i['perm']));
            @endphp
            @if ($hasConsole)
                <div class="ec-nav-group">系统管理</div>
                @foreach ($consoleMenu as $item)
                    @if ($user->hasEcPermission($item['perm']))
                        <a class="ec-nav-link {{ request()->routeIs(str_replace('.users', '*', $item['route']) . '*') ? 'active' : '' }}"
                           href="{{ route($item['route']) }}">
                            <i class="fa-solid {{ $item['icon'] }}"></i><span>{{ $item['label'] }}</span>
                        </a>
                    @endif
                @endforeach
            @endif
        </nav>
    </aside>

    <main class="ec-main">
        <header class="ec-topbar">
            <button class="ec-sidebar-toggle" id="ecSidebarToggle"><i class="fa-solid fa-bars"></i></button>
            <div class="ec-topbar-title">@yield('title', '仪表盘')</div>
            <div class="dropdown ec-user-menu">
                <button class="ec-user-toggle dropdown-toggle d-flex align-items-center gap-2"
                        type="button" id="ecUserMenu" data-bs-toggle="dropdown"
                        aria-expanded="false" aria-label="用户中心">
                    @if ($user?->avatar_path)
                        <img class="ec-avatar ec-avatar-img" src="{{ asset('storage/' . $user->avatar_path) }}" alt="头像">
                    @else
                        <span class="ec-avatar">{{ mb_substr($user?->name ?? '?', 0, 1) }}</span>
                    @endif
                    <span class="user-meta d-none d-sm-flex flex-column text-start">
                        <span class="user-name">{{ $user?->name ?? '未登录' }}</span>
                        <span class="user-role small text-muted">{{ $user?->roleLabel() ?? '' }}</span>
                    </span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="ecUserMenu">
                    <li>
                        <a class="dropdown-item" href="{{ route('ec.password') }}">
                            <i class="fa-solid fa-key me-2"></i>重置密码
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item" href="{{ route('ec.profile') }}">
                            <i class="fa-solid fa-user me-2"></i>个人资料
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item" href="{{ route('ec.avatar') }}">
                            <i class="fa-solid fa-image me-2"></i>更换头像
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
