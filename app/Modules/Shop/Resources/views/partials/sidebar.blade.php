@php
    $badges = \App\Modules\Shop\Support\MenuBadges::counts();
    $u = auth()->user();
    $can = fn (string $code) => $u && $u->canAccess($code);

    // 当前路由所属分组，用于页面加载时只展开对应手风琴面板
    $gBase = Route::is('products.*') || Route::is('categories.*') || Route::is('units.*')
        || Route::is('taxes.*') || Route::is('payment-methods.*') || Route::is('warehouses.*')
        || Route::is('locations.*') || Route::is('suppliers.*') || Route::is('customers.*')
        || Route::is('price-lists.*') || Route::is('sequences.*') || Route::is('products.labels.*');
    $gPurchase = Route::is('purchase-orders.*') || Route::is('receipts.*') || Route::is('purchase-returns.*');
    $gStock = Route::is('movements.*') || Route::is('warehouse.putaway.*') || Route::is('counts.*')
        || Route::is('scraps.*') || Route::is('lots.*') || Route::is('serials.*');
    $gSales = Route::is('sales-returns.*');
    $gFinance = Route::is('statements.*') || Route::is('reconciliations.*') || Route::is('tax-reports.*')
        || Route::is('closing.*') || Route::is('expenses.*') || Route::is('aging.*');
    $gReport = Route::is('financial-reports.*') || Route::is('profit-stock.*');

    // 后台五分组的路由归属
    $gShared = Route::is('ai.chat') || Route::is('ai.docs') || Route::is('ai.notice')
        || Route::is('chat.*') || Route::is('notification.*') || Route::is('wecom.guide');
    $gAdmin = Route::is('admin.users.*') || Route::is('admin.roles.*')
        || Route::is('admin.posts.*') || Route::is('admin.statuses.*');
    $gMaster = $gBase || Route::is('pos.stations.*') || Route::is('pos.receipt-template.*')
        || Route::is('ai-delegation.*') || Route::is('ai.settings') || Route::is('payment-gateways.*')
        || Route::is('wecom.settings');
    $gOps = Route::is('automation.*') || Route::is('backups.*')
        || Route::is('admin.purge.*') || Route::is('audit-logs.*');

    // 菜单可见性：父分组仅在其子项至少一项可见时展开
    $showPos = $can('pos.view') || $can('pos.order.view.own');
    $showSales = $can('sales.order.view') || $can('sales.return.manage');
    $showPurchase = $can('purchase.order.view') || $can('purchase.order.manage') || $can('purchase.return.manage');
    $showWarehouse = $can('warehouse.view') || $can('warehouse.putaway') || $can('warehouse.count') || $can('warehouse.scrap');
    $showFinance = $can('finance.view');
    $showReport = $can('report.view') || $can('finance.report');

    // 后台管理
    $showAdminUser = $can('admin.user.manage');
    $showAdminRole = $can('admin.role.manage');
    $showAdminPost = $can('admin.post.manage');
    $showAdminStatus = $can('admin.status.manage');
    $showAdmin = $showAdminUser || $showAdminRole || $showAdminPost || $showAdminStatus;

    // 基础数据
    $showAdminMaster = $can('admin.master.manage');
    $showAdminPosConfig = $can('admin.pos-config.manage');
    $showAdminAi = $can('admin.ai.setup');
    $showAdminPayment = $can('admin.payment.setup');
    $showMaster = $showAdminMaster || $showAdminPosConfig || $showAdminAi || $showAdminPayment;

    // 运维监控
    $showAdminMonitor = $can('admin.monitor.view');
    $showAdminBackup = $can('admin.db.backup') || $can('admin.db.restore');
    $showAdminPurge = $can('admin.db.purge');
    $showAudit = $can('audit.view');
    $showOps = $showAdminMonitor || $showAdminBackup || $showAdminPurge || $showAudit;

    // 共享功能
    $showSharedChat = $can('shared.chat');
    $showSharedNotification = $can('shared.notification');
@endphp
<aside class="app-sidebar" aria-label="主导航">
    <div class="d-flex align-items-center gap-1 px-3 mb-3">
        <i class="fa-solid fa-store"></i>
        <strong>{{ config('shop.name') }}</strong>
    </div>
    <nav aria-label="模块菜单">
        <ul id="sidebar-nav" class="nav flex-column gap-1 px-2 list-unstyled">

            {{-- 1. 工作台 --}}
            <li class="nav-item">
                <a class="nav-link @if(Route::is('dashboard')) active @endif" href="{{ route('shop.dashboard') }}">
                    <i class="fa-solid fa-gauge-high sidebar-menu-icon"></i>工作台
                </a>
            </li>

            {{-- 2. 共享功能：AI 助手 / 站内聊天 / 通知消息 --}}
            <li class="nav-item nav-group">
                <a class="nav-link nav-group-toggle" href="#sub-shared"
                   data-bs-toggle="collapse" data-bs-target="#sub-shared" data-bs-parent="#sidebar-nav"
                   aria-expanded="{{ $gShared ? 'true' : 'false' }}">
                    <i class="fa-solid fa-share-nodes sidebar-menu-icon"></i>共享功能
                    <i class="fa-solid fa-chevron-down sidebar-chevron"></i>
                </a>
                <ul class="collapse @if($gShared)show @endif nav flex-column gap-1 ps-4 list-unstyled"
                    id="sub-shared" data-bs-parent="#sidebar-nav">
                    <li class="nav-item">
                        <a class="nav-link @if(Route::is('ai.chat') || Route::is('ai.docs') || Route::is('ai.notice')) active @endif" href="{{ route('shop.ai.chat') }}">
                            <i class="fa-solid fa-robot sidebar-menu-icon"></i>AI 智能助手
                        </a>
                    </li>
                    @if ($showSharedChat)
                        <li class="nav-item">
                            <a class="nav-link @if(Route::is('chat.*')) active @endif" href="{{ route('shop.chat.index') }}">
                                <i class="fa-solid fa-comments sidebar-menu-icon"></i>站内聊天
                            </a>
                        </li>
                    @endif
                    @if ($showSharedNotification)
                        <li class="nav-item">
                            <a class="nav-link @if(Route::is('notification.*')) active @endif" href="{{ route('shop.notification.index') }}">
                                <i class="fa-regular fa-bell sidebar-menu-icon"></i>通知消息
                            </a>
                        </li>
                    @endif
                    <li class="nav-item">
                        <a class="nav-link @if(Route::is('wecom.guide')) active @endif" href="{{ route('shop.wecom.guide') }}">
                            <i class="fa-brands fa-weixin sidebar-menu-icon"></i>企业微信
                        </a>
                    </li>
                </ul>
            </li>

            {{-- 3. 后台管理：用户 / 角色 / 岗位 / 状态 --}}
            @if ($showAdmin)
                <li class="nav-item nav-group">
                    <a class="nav-link nav-group-toggle" href="#sub-admin"
                       data-bs-toggle="collapse" data-bs-target="#sub-admin" data-bs-parent="#sidebar-nav"
                       aria-expanded="{{ $gAdmin ? 'true' : 'false' }}">
                        <i class="fa-solid fa-users-gear sidebar-menu-icon"></i>后台管理
                        <i class="fa-solid fa-chevron-down sidebar-chevron"></i>
                    </a>
                    <ul class="collapse @if($gAdmin)show @endif nav flex-column gap-1 ps-4 list-unstyled"
                        id="sub-admin" data-bs-parent="#sidebar-nav">
                        @if ($showAdminUser)
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('admin.users.*')) active @endif" href="{{ route('shop.admin.users.index') }}">
                                    <i class="fa-solid fa-users sidebar-menu-icon"></i>用户管理
                                </a>
                            </li>
                        @endif
                        @if ($showAdminRole)
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('admin.roles.*')) active @endif" href="{{ route('shop.admin.roles.index') }}">
                                    <i class="fa-solid fa-key sidebar-menu-icon"></i>角色管理
                                </a>
                            </li>
                        @endif
                        @if ($showAdminPost)
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('admin.posts.*')) active @endif" href="{{ route('shop.admin.posts.index') }}">
                                    <i class="fa-solid fa-id-card sidebar-menu-icon"></i>岗位管理
                                </a>
                            </li>
                        @endif
                        @if ($showAdminStatus)
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('admin.statuses.*')) active @endif" href="{{ route('shop.admin.statuses.index') }}">
                                    <i class="fa-solid fa-toggle-on sidebar-menu-icon"></i>状态管理
                                </a>
                            </li>
                        @endif
                    </ul>
                </li>
            @endif

            {{-- 4. 基础数据：基础资料 / 收银台与小票配置 / AI 开通引导 / 支付接入引导 --}}
            @if ($showMaster)
                <li class="nav-item nav-group">
                    <a class="nav-link nav-group-toggle" href="#sub-master"
                       data-bs-toggle="collapse" data-bs-target="#sub-master" data-bs-parent="#sidebar-nav"
                       aria-expanded="{{ $gMaster ? 'true' : 'false' }}">
                        <i class="fa-solid fa-database sidebar-menu-icon"></i>基础数据
                        <i class="fa-solid fa-chevron-down sidebar-chevron"></i>
                    </a>
                    <ul class="collapse @if($gMaster)show @endif nav flex-column gap-1 ps-4 list-unstyled"
                        id="sub-master" data-bs-parent="#sidebar-nav">
                        @if ($showAdminMaster)
                            <li class="nav-item">
                                <a class="nav-link @if($gBase) active @endif" href="#sub-base"
                                   data-bs-toggle="collapse" data-bs-parent="#sub-master">
                                    <i class="fa-solid fa-boxes-stacked sidebar-menu-icon"></i>基础资料
                                    <i class="fa-solid fa-chevron-down sidebar-chevron"></i>
                                </a>
                                <ul class="collapse @if($gBase)show @endif nav flex-column gap-1 ps-4 list-unstyled" id="sub-base">
                                    <li class="nav-item">
                                        <a class="nav-link @if(Route::is('products.*')) active @endif" href="{{ route('shop.products.index') }}">
                                            <i class="fa-solid fa-box sidebar-menu-icon"></i>商品
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link @if(Route::is('categories.*')) active @endif" href="{{ route('shop.categories.index') }}">
                                            <i class="fa-solid fa-sitemap sidebar-menu-icon"></i>商品类别
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link @if(Route::is('units.*')) active @endif" href="{{ route('shop.units.index') }}">
                                            <i class="fa-solid fa-ruler sidebar-menu-icon"></i>计量单位
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link @if(Route::is('taxes.*')) active @endif" href="{{ route('shop.taxes.index') }}">
                                            <i class="fa-solid fa-percent sidebar-menu-icon"></i>税率
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link @if(Route::is('payment-methods.*')) active @endif" href="{{ route('shop.payment-methods.index') }}">
                                            <i class="fa-solid fa-credit-card sidebar-menu-icon"></i>支付方式
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link @if(Route::is('warehouses.*')) active @endif" href="{{ route('shop.warehouses.index') }}">
                                            <i class="fa-solid fa-warehouse sidebar-menu-icon"></i>仓库
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link @if(Route::is('locations.*')) active @endif" href="{{ route('shop.locations.index') }}">
                                            <i class="fa-solid fa-map-location-dot sidebar-menu-icon"></i>库位
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link @if(Route::is('suppliers.*')) active @endif" href="{{ route('shop.suppliers.index') }}">
                                            <i class="fa-solid fa-truck-field sidebar-menu-icon"></i>供应商
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link @if(Route::is('customers.*')) active @endif" href="{{ route('shop.customers.index') }}">
                                            <i class="fa-solid fa-users sidebar-menu-icon"></i>客户
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link @if(Route::is('price-lists.*')) active @endif" href="{{ route('shop.price-lists.index') }}">
                                            <i class="fa-solid fa-tags sidebar-menu-icon"></i>价格表
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link @if(Route::is('sequences.*')) active @endif" href="{{ route('shop.sequences.index') }}">
                                            <i class="fa-solid fa-hashtag sidebar-menu-icon"></i>编号规则
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link @if(Route::is('products.labels.*')) active @endif" href="{{ route('shop.products.labels.index') }}">
                                            <i class="fa-solid fa-barcode sidebar-menu-icon"></i>标签打印
                                        </a>
                                    </li>
                                </ul>
                            </li>
                        @endif
                        @if ($showAdminPosConfig)
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('pos.stations.*')) active @endif" href="{{ route('shop.pos.stations.index') }}">
                                    <i class="fa-solid fa-desktop sidebar-menu-icon"></i>收银台配置
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('pos.receipt-template.*')) active @endif" href="{{ route('shop.pos.receipt-template.index') }}">
                                    <i class="fa-solid fa-scroll sidebar-menu-icon"></i>小票模板
                                </a>
                            </li>
                        @endif
                        @if ($showAdminAi)
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('ai.settings')) active @endif" href="{{ route('shop.ai.settings') }}">
                                    <i class="fa-solid fa-robot sidebar-menu-icon"></i>AI 开通引导与设置
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('ai-delegation.*')) active @endif" href="{{ route('shop.ai-delegation.index') }}">
                                    <i class="fa-solid fa-user-shield sidebar-menu-icon"></i>AI 授权中心
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('wecom.settings')) active @endif" href="{{ route('shop.wecom.settings') }}">
                                    <i class="fa-brands fa-weixin sidebar-menu-icon"></i>企业微信设置
                                </a>
                            </li>
                        @endif
                        @if ($showAdminPayment)
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('payment-gateways.*')) active @endif" href="{{ route('shop.payment-gateways.index') }}">
                                    <i class="fa-solid fa-plug-circle-check sidebar-menu-icon"></i>微信/支付宝接入引导
                                </a>
                            </li>
                        @endif
                    </ul>
                </li>
            @endif

            {{-- 5. 运维监控：定时任务与队列 / 备份恢复 / 垃圾清理 / 审计日志 --}}
            @if ($showOps)
                <li class="nav-item nav-group">
                    <a class="nav-link nav-group-toggle" href="#sub-ops"
                       data-bs-toggle="collapse" data-bs-target="#sub-ops" data-bs-parent="#sidebar-nav"
                       aria-expanded="{{ $gOps ? 'true' : 'false' }}">
                        <i class="fa-solid fa-heart-pulse sidebar-menu-icon"></i>运维监控
                        <i class="fa-solid fa-chevron-down sidebar-chevron"></i>
                    </a>
                    <ul class="collapse @if($gOps)show @endif nav flex-column gap-1 ps-4 list-unstyled"
                        id="sub-ops" data-bs-parent="#sidebar-nav">
                        @if ($showAdminMonitor)
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('automation.*')) active @endif" href="{{ route('shop.automation.index') }}">
                                    <i class="fa-solid fa-tower-broadcast sidebar-menu-icon"></i>定时任务与队列
                                </a>
                            </li>
                        @endif
                        @if ($showAdminBackup)
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('backups.*')) active @endif" href="{{ route('shop.backups.index') }}">
                                    <i class="fa-solid fa-database sidebar-menu-icon"></i>数据库备份与恢复
                                </a>
                            </li>
                        @endif
                        @if ($showAdminPurge)
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('admin.purge.*')) active @endif" href="{{ route('shop.admin.purge.index') }}">
                                    <i class="fa-solid fa-broom sidebar-menu-icon"></i>垃圾数据清理
                                </a>
                            </li>
                        @endif
                        @if ($showAudit)
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('audit-logs.*')) active @endif" href="{{ route('shop.audit-logs.index') }}">
                                    <i class="fa-solid fa-clipboard-list sidebar-menu-icon"></i>审计日志
                                </a>
                            </li>
                        @endif
                    </ul>
                </li>
            @endif

            {{-- 前台业务分组：按岗位权限分别呈现，与后台菜单互不重叠 --}}
            @if ($showPos)
                {{-- POS 收银 --}}
                <li class="nav-item nav-group">
                    <a class="nav-link nav-group-toggle" href="#sub-pos"
                       data-bs-toggle="collapse" data-bs-target="#sub-pos" data-bs-parent="#sidebar-nav"
                       aria-expanded="false">
                        <i class="fa-solid fa-cash-register sidebar-menu-icon"></i>POS 收银
                        <i class="fa-solid fa-chevron-down sidebar-chevron"></i>
                    </a>
                    <ul class="collapse @if(Route::is('pos.index') || Route::is('pos.cart.*') || Route::is('pos.saved.*') || Route::is('pos.checkout') || Route::is('pos.search') || Route::is('pos.payment-methods')) show @endif nav flex-column gap-1 ps-4 list-unstyled"
                        id="sub-pos" data-bs-parent="#sidebar-nav">
                        @if ($can('pos.view'))
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('pos.index') || Route::is('pos.cart.*') || Route::is('pos.saved.*') || Route::is('pos.checkout') || Route::is('pos.search') || Route::is('pos.payment-methods')) active @endif" href="{{ route('shop.pos.index') }}">
                                    <i class="fa-solid fa-cash-register sidebar-menu-icon"></i>收银台
                                </a>
                            </li>
                        @endif
                        @if ($can('pos.order.view.own'))
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('pos.orders.*')) active @endif" href="{{ route('shop.pos.orders.index') }}">
                                    <i class="fa-solid fa-receipt sidebar-menu-icon"></i>当班订单
                                </a>
                            </li>
                        @endif
                    </ul>
                </li>
            @endif

            @if ($showSales)
                {{-- 销售管理 --}}
                <li class="nav-item nav-group">
                    <a class="nav-link nav-group-toggle" href="#sub-sales"
                       data-bs-toggle="collapse" data-bs-target="#sub-sales" data-bs-parent="#sidebar-nav"
                       aria-expanded="{{ $gSales ? 'true' : 'false' }}">
                        <i class="fa-solid fa-cart-shopping sidebar-menu-icon"></i>销售管理
                        <span class="menu-badge @if ($badges['pending_ship'] === 0) is-zero @endif" aria-label="待发货 {{ $badges['pending_ship'] }} 单">{{ $badges['pending_ship'] }}</span>
                        <i class="fa-solid fa-chevron-down sidebar-chevron"></i>
                    </a>
                    <ul class="collapse @if($gSales)show @endif nav flex-column gap-1 ps-4 list-unstyled"
                        id="sub-sales" data-bs-parent="#sidebar-nav">
                        @if ($can('sales.return.manage'))
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('sales-returns.*')) active @endif" href="{{ route('shop.sales-returns.index') }}">
                                    <i class="fa-solid fa-rotate-left sidebar-menu-icon"></i>销售退货
                                </a>
                            </li>
                        @endif
                    </ul>
                </li>
            @endif

            @if ($showPurchase)
                {{-- 采购管理 --}}
                <li class="nav-item nav-group">
                    <a class="nav-link nav-group-toggle" href="#sub-purchase"
                       data-bs-toggle="collapse" data-bs-target="#sub-purchase" data-bs-parent="#sidebar-nav"
                       aria-expanded="{{ $gPurchase ? 'true' : 'false' }}">
                        <i class="fa-solid fa-truck sidebar-menu-icon"></i>采购管理
                        <span class="menu-badge @if ($badges['pending_receive'] === 0) is-zero @endif" aria-label="待收货 {{ $badges['pending_receive'] }} 单">{{ $badges['pending_receive'] }}</span>
                        <i class="fa-solid fa-chevron-down sidebar-chevron"></i>
                    </a>
                    <ul class="collapse @if($gPurchase)show @endif nav flex-column gap-1 ps-4 list-unstyled"
                        id="sub-purchase" data-bs-parent="#sidebar-nav">
                        @if ($can('purchase.order.view') || $can('purchase.order.manage'))
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('purchase-orders.*')) active @endif" href="{{ route('shop.purchase-orders.index') }}">
                                    <i class="fa-solid fa-file-invoice sidebar-menu-icon"></i>采购订单
                                </a>
                            </li>
                        @endif
                        @if ($can('purchase.order.view'))
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('receipts.*')) active @endif" href="{{ route('shop.receipts.index') }}">
                                    <i class="fa-solid fa-dolly sidebar-menu-icon"></i>收货入库
                                </a>
                            </li>
                        @endif
                        @if ($can('purchase.return.manage'))
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('purchase-returns.*')) active @endif" href="{{ route('shop.purchase-returns.index') }}">
                                    <i class="fa-solid fa-rotate-left sidebar-menu-icon"></i>采购退货
                                </a>
                            </li>
                        @endif
                    </ul>
                </li>
            @endif

            @if ($showWarehouse)
                {{-- 仓储管理 --}}
                <li class="nav-item nav-group">
                    <a class="nav-link nav-group-toggle" href="#sub-stock"
                       data-bs-toggle="collapse" data-bs-target="#sub-stock" data-bs-parent="#sidebar-nav"
                       aria-expanded="{{ $gStock ? 'true' : 'false' }}">
                        <i class="fa-solid fa-warehouse sidebar-menu-icon"></i>仓储管理
                        <span class="menu-badge @if ($badges['low_stock'] === 0) is-zero @endif" aria-label="低库存 {{ $badges['low_stock'] }} 个商品">{{ $badges['low_stock'] }}</span>
                        <i class="fa-solid fa-chevron-down sidebar-chevron"></i>
                    </a>
                    <ul class="collapse @if($gStock)show @endif nav flex-column gap-1 ps-4 list-unstyled"
                        id="sub-stock" data-bs-parent="#sidebar-nav">
                        @if ($can('warehouse.view'))
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('movements.*')) active @endif" href="{{ route('shop.movements.index') }}">
                                    <i class="fa-solid fa-arrow-right-arrow-left sidebar-menu-icon"></i>库存流水
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('lots.*')) active @endif" href="{{ route('shop.lots.index') }}">
                                    <i class="fa-solid fa-hourglass-half sidebar-menu-icon"></i>批次效期预警
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('serials.*')) active @endif" href="{{ route('shop.serials.index') }}">
                                    <i class="fa-solid fa-barcode sidebar-menu-icon"></i>序列号台账
                                </a>
                            </li>
                        @endif
                        @if ($can('warehouse.putaway'))
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('warehouse.putaway.*')) active @endif" href="{{ route('shop.warehouse.putaway.index') }}">
                                    <i class="fa-solid fa-box-open sidebar-menu-icon"></i>上架调拨
                                </a>
                            </li>
                        @endif
                        @if ($can('warehouse.count'))
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('counts.*')) active @endif" href="{{ route('shop.counts.index') }}">
                                    <i class="fa-solid fa-clipboard-check sidebar-menu-icon"></i>盘点单
                                </a>
                            </li>
                        @endif
                        @if ($can('warehouse.scrap'))
                            <li class="nav-item">
                                <a class="nav-link @if(Route::is('scraps.*')) active @endif" href="{{ route('shop.scraps.index') }}">
                                    <i class="fa-solid fa-trash-can sidebar-menu-icon"></i>报废单
                                </a>
                            </li>
                        @endif
                    </ul>
                </li>
            @endif

            @if ($showFinance)
                {{-- 财务会计 --}}
                <li class="nav-item nav-group">
                    <a class="nav-link nav-group-toggle" href="#sub-finance"
                       data-bs-toggle="collapse" data-bs-target="#sub-finance" data-bs-parent="#sidebar-nav"
                       aria-expanded="{{ $gFinance ? 'true' : 'false' }}">
                        <i class="fa-solid fa-book-open sidebar-menu-icon"></i>财务会计
                        <i class="fa-solid fa-chevron-down sidebar-chevron"></i>
                    </a>
                    <ul class="collapse @if($gFinance)show @endif nav flex-column gap-1 ps-4 list-unstyled"
                        id="sub-finance" data-bs-parent="#sidebar-nav">
                        <li class="nav-item">
                            <a class="nav-link @if(Route::is('statements.*')) active @endif" href="{{ route('shop.statements.index') }}">
                                <i class="fa-solid fa-handshake-angle sidebar-menu-icon"></i>客户/供应商对账
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link @if(Route::is('reconciliations.*')) active @endif" href="{{ route('shop.reconciliations.index') }}">
                                <i class="fa-solid fa-building-columns sidebar-menu-icon"></i>银行对账
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link @if(Route::is('tax-reports.*')) active @endif" href="{{ route('shop.tax-reports.index') }}">
                                <i class="fa-solid fa-percent sidebar-menu-icon"></i>税费归集
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link @if(Route::is('closing.*')) active @endif" href="{{ route('shop.closing.index') }}">
                                <i class="fa-solid fa-lock sidebar-menu-icon"></i>期末结账
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link @if(Route::is('expenses.*')) active @endif" href="{{ route('shop.expenses.index') }}">
                                <i class="fa-solid fa-receipt sidebar-menu-icon"></i>费用报销
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link @if(Route::is('aging.*')) active @endif" href="{{ route('shop.aging.index') }}">
                                <i class="fa-solid fa-clock sidebar-menu-icon"></i>账龄表
                            </a>
                        </li>
                    </ul>
                </li>
            @endif

            @if ($showReport)
                {{-- 报表中心 --}}
                <li class="nav-item nav-group">
                    <a class="nav-link nav-group-toggle" href="#sub-report"
                       data-bs-toggle="collapse" data-bs-target="#sub-report" data-bs-parent="#sidebar-nav"
                       aria-expanded="{{ $gReport ? 'true' : 'false' }}">
                        <i class="fa-solid fa-chart-line sidebar-menu-icon"></i>报表中心
                        <i class="fa-solid fa-chevron-down sidebar-chevron"></i>
                    </a>
                    <ul class="collapse @if($gReport)show @endif nav flex-column gap-1 ps-4 list-unstyled"
                        id="sub-report" data-bs-parent="#sidebar-nav">
                        <li class="nav-item">
                            <a class="nav-link @if(Route::is('financial-reports.*')) active @endif" href="{{ route('shop.financial-reports.index') }}">
                                <i class="fa-solid fa-file-invoice-dollar sidebar-menu-icon"></i>三大财务报表
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link @if(Route::is('profit-stock.*')) active @endif" href="{{ route('shop.profit-stock.index') }}">
                                <i class="fa-solid fa-chart-pie sidebar-menu-icon"></i>毛利与存货估值
                            </a>
                        </li>
                    </ul>
                </li>
            @endif
        </ul>
    </nav>
</aside>
