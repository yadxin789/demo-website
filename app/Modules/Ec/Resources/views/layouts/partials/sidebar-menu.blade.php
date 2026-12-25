{{-- EC 侧栏菜单：结构对齐 PM（ul.nav.flex-column + li.nav-item + a.nav-link），按岗位权限过滤 --}}
@php
    $user = auth('ec')->user();
    $can = fn (string $perm): bool => $user !== null && $user->hasEcPermission($perm);
    $consoleMenu = [
        ['perm' => 'system.user.manage', 'route' => 'ec.console.users', 'icon' => 'fa-users', 'label' => '用户管理'],
        ['perm' => 'system.user.manage', 'route' => 'ec.console.tenants', 'icon' => 'fa-building-o', 'label' => '租户概览'],
        ['perm' => 'system.department.manage', 'route' => 'ec.console.departments', 'icon' => 'fa-building', 'label' => '部门管理'],
        ['perm' => 'system.position.manage', 'route' => 'ec.console.positions', 'icon' => 'fa-id-badge', 'label' => '岗位管理'],
        ['perm' => 'system.role.manage', 'route' => 'ec.console.roles', 'icon' => 'fa-key', 'label' => '角色管理'],
        ['perm' => 'system.parameter.manage', 'route' => 'ec.console.ai-guide', 'icon' => 'fa-sliders', 'label' => 'AI 开通与设置'],
        ['perm' => 'system.audit.view', 'route' => 'ec.console.ops', 'icon' => 'fa-file-text', 'label' => '操作审计'],
        ['perm' => 'system.parameter.manage', 'route' => 'ec.console.settings', 'icon' => 'fa-cog', 'label' => '参数设置'],
    ];
    $businessMenu = [
        ['perm' => 'platform.view', 'route' => 'ec.platform.index', 'icon' => 'fa-store', 'label' => '平台档案'],
        ['perm' => 'platform.manage', 'route' => 'ec.platform.guides', 'icon' => 'fa-link', 'label' => '平台链接引导'],
        ['perm' => 'shop.view', 'route' => 'ec.shop.index', 'icon' => 'fa-shopping-bag', 'label' => '店铺管理'],
        ['perm' => 'product.view', 'route' => 'ec.product.index', 'icon' => 'fa-cube', 'label' => '商品中心'],
        ['perm' => 'product.view', 'route' => 'ec.brand.index', 'icon' => 'fa-tags', 'label' => '品牌管理'],
        ['perm' => 'product.view', 'route' => 'ec.category.index', 'icon' => 'fa-sitemap', 'label' => '分类管理'],
        ['perm' => 'order.view', 'route' => 'ec.order.index', 'icon' => 'fa-shopping-cart', 'label' => '订单履约'],
        ['perm' => 'order.view', 'route' => 'ec.order.exceptions', 'icon' => 'fa-triangle-exclamation', 'label' => '异常订单'],
        ['perm' => 'aftersale.view', 'route' => 'ec.aftersale.index', 'icon' => 'fa-headset', 'label' => '售后中心'],
        ['perm' => 'inventory.view', 'route' => 'ec.inventory.index', 'icon' => 'fa-cubes', 'label' => '库存仓储'],
        ['perm' => 'inventory.document.manage', 'route' => 'ec.inventory.adjust', 'icon' => 'fa-pencil-square', 'label' => '库存调整'],
        ['perm' => 'inventory.view', 'route' => 'ec.inventory.document.index', 'icon' => 'fa-file-list', 'label' => '库存单据'],
        ['perm' => 'inventory.view', 'route' => 'ec.inventory.warehouses', 'icon' => 'fa-building', 'label' => '仓库管理'],
        ['perm' => 'inventory.view', 'route' => 'ec.inventory.reservations', 'icon' => 'fa-lock', 'label' => '库存预留'],
        ['perm' => 'inventory.view', 'route' => 'ec.inventory.warnings', 'icon' => 'fa-bell-o', 'label' => '补货预警'],
        ['perm' => 'inventory.sync.view', 'route' => 'ec.inventory.syncLogs', 'icon' => 'fa-refresh', 'label' => '同步日志'],
        ['perm' => 'batch.view', 'route' => 'ec.batch.index', 'icon' => 'fa-layer-group', 'label' => '批次库位'],
        ['perm' => 'packing.view', 'route' => 'ec.packing.index', 'icon' => 'fa-box', 'label' => '打包台'],
        ['perm' => 'purchase.view', 'route' => 'ec.supplier.index', 'icon' => 'fa-truck', 'label' => '供应商'],
        ['perm' => 'purchase.view', 'route' => 'ec.request.index', 'icon' => 'fa-file-text-o', 'label' => '采购申请'],
        ['perm' => 'purchase.view', 'route' => 'ec.po.index', 'icon' => 'fa-cart-arrow-down', 'label' => '采购单'],
        ['perm' => 'promotion.view', 'route' => 'ec.promotion.index', 'icon' => 'fa-bullhorn', 'label' => '促销规则'],
        ['perm' => 'currency.view', 'route' => 'ec.currency.index', 'icon' => 'fa-exchange', 'label' => '币种汇率'],
        ['perm' => 'approval.view', 'route' => 'ec.approval.index', 'icon' => 'fa-check-square', 'label' => '审批中心'],
        ['perm' => 'customer.view', 'route' => 'ec.customer.index', 'icon' => 'fa-address-book', 'label' => '客户管理'],
        ['perm' => 'customer.manage', 'route' => 'ec.customer.groups', 'icon' => 'fa-bookmark', 'label' => '客户分组'],
        ['perm' => 'finance.view', 'route' => 'ec.finance.transactions', 'icon' => 'fa-money', 'label' => '财务台账'],
        ['perm' => 'report.view', 'route' => 'ec.report.sales', 'icon' => 'fa-line-chart', 'label' => '经营报表'],
        ['perm' => 'integration.view', 'route' => 'ec.integration.index', 'icon' => 'fa-exchange', 'label' => '集成同步'],
        ['perm' => 'integration.view', 'route' => 'ec.connector.accounts', 'icon' => 'fa-plug', 'label' => '账号授权'],
        ['perm' => 'integration.view', 'route' => 'ec.connector.logs', 'icon' => 'fa-terminal', 'label' => 'API 日志'],
        ['perm' => 'integration.view', 'route' => 'ec.connector.webhooks', 'icon' => 'fa-envelope-open', 'label' => 'Webhook 事件'],
        ['perm' => 'integration.view', 'route' => 'ec.connector.mappings', 'icon' => 'fa-random', 'label' => '状态映射'],
    ];
@endphp
<ul class="nav flex-column" role="navigation">
    @if ($can('dashboard.view'))
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('ec.dashboard') ? 'active' : '' }}" href="{{ route('ec.dashboard') }}">
                <i class="fa fa-home me-2"></i> 仪表盘
            </a>
        </li>
    @endif

    @if ($can('shared.notification'))
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('ec.notifications*') ? 'active' : '' }}" href="{{ route('ec.notifications') }}">
                <i class="fa fa-bell me-2"></i> 通知中心
                @if (($unread ?? 0) > 0)
                    <span class="badge bg-danger ms-1">{{ $unread > 99 ? '99+' : $unread }}</span>
                @endif
            </a>
        </li>
    @endif

    @if ($can('shared.chat'))
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('ec.chat*') ? 'active' : '' }}" href="{{ route('ec.chat') }}">
                <i class="fa fa-comments me-2"></i> 全员聊天室
            </a>
        </li>
    @endif

    @if ($can('shared.ai'))
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('ec.ai*') ? 'active' : '' }}" href="{{ route('ec.ai') }}">
                <i class="fa fa-robot me-2"></i> AI 智能助手
            </a>
        </li>
    @endif

    @foreach ($consoleMenu as $item)
        @if ($can($item['perm']))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs($item['route'] . '*') ? 'active' : '' }}" href="{{ route($item['route']) }}">
                    <i class="fa {{ $item['icon'] }} me-2"></i> {{ $item['label'] }}
                </a>
            </li>
        @endif
    @endforeach

    @foreach ($businessMenu as $item)
        @if ($can($item['perm']))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs(str_replace('.index', '*', $item['route'])) ? 'active' : '' }}" href="{{ route($item['route']) }}">
                    <i class="fa {{ $item['icon'] }} me-2"></i> {{ $item['label'] }}
                </a>
            </li>
        @endif
    @endforeach
</ul>
