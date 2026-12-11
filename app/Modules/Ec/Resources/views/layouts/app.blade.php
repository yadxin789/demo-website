<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', '仪表盘') · {{ config('products.products.ec.label') }}</title>
    <link rel="icon" href="{{ asset(config('ec.assets.favicon')) }}">
    <link rel="stylesheet" href="{{ asset('assets/ec/vendor/bootstrap/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/ec/vendor/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset(config('ec.assets.css')) }}">
    <style>
        /* 与 PM 演示系统同源的顶栏 / 侧栏外观 */
        #mobileSidebar .nav-link { color: #fff; padding: 10px 16px; }
        #mobileSidebar .nav-link.active { background: rgba(255,255,255,.14); color: #fff; }
        #mobileSidebar .badge { font-size: 11px; }
        @media (max-width: 991.98px) { .navbar .navbar-nav { flex-direction: row; flex-wrap: nowrap; } }
        @media (max-width: 575.98px) { .user-info .user-name, .user-info .user-role { display: none; } }
        body { background-color: #f5f7fa; }
        .sidebar {
            min-height: 100vh;
            background: linear-gradient(180deg, #1a1a2e 0%, #16213e 100%);
        }
        .sidebar a { color: #fff; text-decoration: none; }
        .sidebar a:hover { background-color: rgba(255, 255, 255, 0.1); }
        .sidebar .active {
            background-color: rgba(102, 126, 234, 0.3);
            border-left: 3px solid #667eea;
        }
        .navbar {
            background: #fff;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        .user-info { display: flex; align-items: center; padding: 0.5rem 1rem; }
        .user-avatar {
            width: 36px; height: 36px; border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex; align-items: center; justify-content: center;
            color: white; font-weight: bold; margin-right: 0.75rem;
            overflow: hidden; flex: none;
        }
        .user-avatar img { width: 36px; height: 36px; object-fit: cover; }
        .user-name { color: #333; font-size: 0.9rem; line-height: 1.2; }
        .user-role { color: #666; font-size: 0.75rem; line-height: 1.2; }
        .stat-card { transition: transform 0.2s, box-shadow 0.2s; }
        .stat-card:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1); }
    </style>
    <style>:root { --brand: {{ config('products.products.ec.theme.primary') }}; --brand-dark: {{ config('products.products.ec.theme.accent') }}; }</style>
    <link rel="stylesheet" href="{{ asset('assets/shared/css/shell.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/shared/css/responsive.css') }}">
    <script defer src="{{ asset('assets/shared/js/responsive.js') }}"></script>
    @stack('styles')
</head>
<body class="ec-shell">
    @php
        $currentUser = auth('ec')->user();
        $userName = $currentUser?->name ?? '未登录';
        $userRole = $currentUser && method_exists($currentUser, 'roleLabel') ? $currentUser->roleLabel() : '';
        $unread = \App\Modules\Ec\Http\Controllers\NotificationController::unreadCount();
    @endphp

    <div class="container-fluid">
        <div class="row">
            <nav class="col-md-2 d-none d-md-block sidebar" aria-label="主导航">
                <div class="sidebar-sticky">
                    <div class="p-4">
                        <h3 class="text-white text-center">多平台电商统一管理</h3>
                        <p class="mb-0" style="color: #aaa;">多平台店铺 · 订单 · 库存一体化</p>
                    </div>
                    @include('ec::layouts.partials.sidebar-menu', ['unread' => $unread])
                </div>
            </nav>

            <main role="main" class="col-md-10 ms-sm-auto px-4">
                <nav class="navbar navbar-expand-lg navbar-light">
                    <div class="container-fluid">
                        <button class="navbar-toggler d-md-none me-2" type="button" data-bs-toggle="offcanvas"
                                data-bs-target="#mobileSidebar" aria-controls="mobileSidebar" aria-label="打开导航菜单">
                            <span class="navbar-toggler-icon"></span>
                        </button>
                        <div class="navbar-collapse justify-content-end" id="navbarNav" style="display: flex !important; flex-basis: auto;">
                            <ul class="navbar-nav">
                                <li class="nav-item">
                                    <a class="nav-link" href="{{ route('ec.notifications') }}" title="通知中心" style="display: flex; align-items: center;">
                                        <i class="fa fa-bell" style="font-size: 18px;"></i>
                                        @if ($unread > 0)
                                            <span class="badge rounded-pill ms-1" style="background-color: #dc3545; color: white; min-width: 20px; height: 20px; border-radius: 50%; font-size: 12px; display: inline-flex; align-items: center; justify-content: center; padding: 0 5px;">{{ $unread > 99 ? '99+' : $unread }}</span>
                                        @endif
                                    </a>
                                </li>

                                <li class="nav-item dropdown user-info">
                                    <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="userMenu"
                                       role="button" data-bs-toggle="dropdown" aria-expanded="false" title="用户中心">
                                        <div class="user-avatar">
                                            @if ($currentUser?->avatar_path)
                                                <img src="{{ asset('storage/' . $currentUser->avatar_path) }}" alt="用户头像">
                                            @else
                                                {{ mb_substr($userName, 0, 1) }}
                                            @endif
                                        </div>
                                        <div>
                                            <div class="user-name">{{ $userName }}</div>
                                            <div class="user-role">{{ $userRole }}</div>
                                        </div>
                                    </a>
                                    <ul class="dropdown-menu dropdown-menu-end shadow" aria-labelledby="userMenu" style="min-width: 170px;">
                                        <li>
                                            <a class="dropdown-item" href="{{ route('ec.password') }}">
                                                <i class="fa fa-key me-2"></i>重置密码
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item" href="{{ route('ec.profile') }}">
                                                <i class="fa fa-user me-2"></i>个人资料
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item" href="{{ route('ec.avatar') }}">
                                                <i class="fa fa-image me-2"></i>更换头像
                                            </a>
                                        </li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li>
                                            <form method="POST" action="{{ route('ec.logout') }}" onsubmit="return confirm('确定退出登录？')">
                                                @csrf
                                                <button type="submit" class="dropdown-item">
                                                    <i class="fa fa-sign-out me-2"></i>退出登录
                                                </button>
                                            </form>
                                        </li>
                                    </ul>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link" href="{{ route('ec.wecom') }}" title="企业微信" style="display: flex; align-items: center;">
                                        <i class="fab fa-weixin" style="font-size: 18px;"></i>
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>
                </nav>

                @yield('content')
            </main>
        </div>
    </div>

    <div class="modal fade" id="globalMessageModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header" id="globalMessageHeader">
                    <h5 class="modal-title" id="globalMessageTitle"></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="关闭"></button>
                </div>
                <div class="modal-body" id="globalMessageBody"></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal" id="globalMessageBtn">确认</button>
                </div>
            </div>
        </div>
    </div>

    <div class="offcanvas offcanvas-start d-md-none" tabindex="-1" id="mobileSidebar" aria-labelledby="mobileSidebarLabel"
         style="background: linear-gradient(180deg, #1a1a2e 0%, #16213e 100%); color: #fff; max-width: 280px;">
        <div class="offcanvas-header border-bottom border-secondary">
            <h5 class="offcanvas-title text-white" id="mobileSidebarLabel">多平台电商统一管理</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="关闭"></button>
        </div>
        <div class="offcanvas-body p-0">
            @include('ec::layouts.partials.sidebar-menu', ['unread' => $unread])
        </div>
    </div>

    <script src="{{ asset('assets/ec/vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset(config('ec.assets.js')) }}"></script>
    <script>
        let ecModalInstance = null;
        function showGlobalModal(type, title, message) {
            const modal = document.getElementById('globalMessageModal');
            if (!modal) return;
            if (!ecModalInstance) ecModalInstance = new bootstrap.Modal(modal);
            const header = document.getElementById('globalMessageHeader');
            const titleEl = document.getElementById('globalMessageTitle');
            const body = document.getElementById('globalMessageBody');
            const btn = document.getElementById('globalMessageBtn');
            header.className = 'modal-header';
            btn.className = 'btn';
            if (type === 'success') {
                header.classList.add('bg-success', 'text-white');
                btn.classList.add('btn-success');
                titleEl.innerHTML = '<i class="fa fa-check-circle me-2"></i> ' + title;
            } else if (type === 'warning') {
                header.classList.add('bg-warning', 'text-dark');
                btn.classList.add('btn-warning');
                titleEl.innerHTML = '<i class="fa fa-info-circle me-2"></i> ' + title;
            } else {
                header.classList.add('bg-danger', 'text-white');
                btn.classList.add('btn-danger');
                titleEl.innerHTML = '<i class="fa fa-exclamation-circle me-2"></i> ' + title;
            }
            body.innerHTML = message ? String(message).split("\n").join('<br>') : '';
            ecModalInstance.show();
        }
        (function showServerSideMessages() {
            @if(session('status'))
            showGlobalModal('success', '操作成功', @json(session('status')));
            @endif
            @if(session('error'))
            showGlobalModal('danger', '操作失败', @json(session('error')));
            @endif
            @php
                $_errorStr = '';
                if ($errors->has('error')) {
                    $_errorStr = $errors->first('error');
                } elseif ($errors->any()) {
                    $_errorStr = implode("\n", $errors->all());
                }
            @endphp
            @if($_errorStr !== '')
            showGlobalModal('danger', @json($errors->has('error') ? '操作失败' : '表单验证失败'), @json($_errorStr));
            @endif
        })();
    </script>
    @stack('scripts')
</body>
</html>
