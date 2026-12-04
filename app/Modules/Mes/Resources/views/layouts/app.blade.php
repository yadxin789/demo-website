<!doctype html>
<html lang="zh-CN">
<head>
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/mes/favicon.svg') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', '工作台') · 智能制造 MES</title>
    <link rel="stylesheet" href="{{ asset('assets/mes/vendor/bootstrap/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/mes/vendor/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/mes/mes.css') }}?v=20261204">
    @stack('styles')
    {{-- 五产品统一外框皮肤（S10）：放在最后加载，覆盖本产品自带样式 --}}
    <style>:root { --brand: {{ config('products.products.mes.theme.primary') }}; --brand-dark: {{ config('products.products.mes.theme.accent') }}; }</style>
    <link rel="stylesheet" href="{{ asset('assets/shared/css/shell.css') }}">
    <style>
        .mes-org-switch { padding: 0 18px 12px; }
        .mes-org-switch label { display:block; font-size:11px; letter-spacing:.08em; text-transform:uppercase; color:#7f8ea6; margin-bottom:5px; }
        .mes-org-switch select { width:100%; font-size:12px; padding:6px 8px; border-radius:7px; border:1px solid rgba(255,255,255,.16); background:rgba(255,255,255,.08); color:#e8f2ff; }
        .mes-org-switch option, .mes-org-switch optgroup { color:#16233f; background:#fff; }
        .org-tree-line { border-left:2px solid #dbe6f2; margin-left:10px; padding-left:12px; }
        .org-node { display:flex; align-items:center; gap:8px; padding:7px 0; }
        .org-node .code { font-family:ui-monospace,Consolas,monospace; font-size:11px; color:#8593a8; }
    </style>
    {{-- 移动端适配（S19）：抽屉式侧栏 + 表格横向滚动 --}}
    <link rel="stylesheet" href="{{ asset('assets/shared/css/responsive.css') }}">
    <script defer src="{{ asset('assets/shared/js/responsive.js') }}?v=20261204"></script>
</head>
<body class="mes-body @yield('body_class')">
@php
    $me = auth('mes')->user();
    $perm = fn (string $code) => $me && $me->hasPermissionTo($code, 'mes');
    $isAdmin = $me?->hasRole('admin') ?? false;

    $canWorkOrder = $perm('work-order.view');
    $canSchedule = $perm('schedule.view');
    $canReportLog = $perm('report.view');
    $canIssue = $perm('issue.manage');
    $canReceipt = $perm('receipt.view');
    $canTrace = $perm('trace.view');
    $canRecall = $perm('recall.view');
    $canSop = $perm('sop.view');
    $canKanban = $perm('kanban.view');
    $canAndon = $perm('andon.view');
    $canMaster = $perm('master.view');
    $canTooling = $perm('tooling.view');
    $canSkill = $perm('skill.view');
    $canWip = $perm('wip.view');
    $canQuality = $perm('quality.view');
    $canEquip = $perm('equipment.view');
    $canEnergy = $perm('energy.view');
    $canCost = $perm('cost.view');
    $canDoc = $perm('document.view');
    $canImport = $perm('import.run');
    $canAi = $perm('ai.view');
    $canOrg = $perm('org.view');
    $canShift = $perm('shift.view');
    $currentShiftName = app(\App\Modules\Mes\Services\ShiftService::class)->currentShift()?->name ?? '非排班时间';
    $orgScope = app(\App\Modules\Mes\Services\OrgScope::class);
    $isOperator = $me?->primaryRoleName() === 'operator';
    $roleNames = $me?->getRoleNames() ?? collect();
    $activeDelegations = app(\App\Modules\Mes\Services\DelegationService::class)->activeFor($me);

    $canOutput = $perm('report.output');
    $canYield = $perm('report.yield');
    $canLabor = $perm('report.labor');
    $canOee = $perm('report.oee');

    $showFloor = $canWorkOrder || $canSchedule || $canReportLog || $canIssue || $canReceipt
        || $canTrace || $canRecall || $canSop || $canDoc || $canKanban || $canAndon || $canWip || $canShift;
    $showReport = $canOutput || $canYield || $canLabor || $canOee;
@endphp
<div class="mes-shell">
    <aside class="mes-side">
        <div class="mes-side-brand">
            <span class="mark">MES</span>
            <span class="txt">
                <b>{{ $orgScope->shortLabel() }}</b>
                <span>{{ $orgScope->hasScope() ? $orgScope->label() : '深圳 / 惠州 · 多车间' }}</span>
            </span>
        </div>

        @if ($canOrg)
            <form method="post" action="{{ route('mes.organization.switch') }}" class="mes-org-switch">
                @csrf
                <label><i class="fa-solid fa-sitemap"></i> 组织视角</label>
                <select name="scope" onchange="this.form.submit()">
                    <option value="all" @selected(! $orgScope->hasScope())>全部工厂 · 全车间</option>
                    @foreach ($orgScope->factories() as $fac)
                        <optgroup label="{{ $fac->name }}">
                            <option value="factory:{{ $fac->id }}" @selected($orgScope->optionValue() === 'factory:'.$fac->id)>
                                厂 · {{ $fac->name }}
                            </option>
                            @foreach ($fac->workshops as $ws)
                                <option value="workshop:{{ $ws->id }}" @selected($orgScope->optionValue() === 'workshop:'.$ws->id)>
                                    　车间 · {{ $ws->name }}
                                </option>
                                @foreach ($ws->lines as $ln)
                                    <option value="line:{{ $ln->id }}" @selected($orgScope->optionValue() === 'line:'.$ln->id)>
                                        　　{{ $ln->name }}
                                    </option>
                                @endforeach
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </form>
        @endif

        <nav class="mes-nav">
            @unless ($isAdmin)
                {{-- 操作员首屏就是我的任务，不再重复放“工作台”，菜单控制在 6 项以内 --}}
                @if ($me?->primaryRoleName() !== 'operator')
                    <a class="{{ request()->routeIs('mes.dashboard') ? 'on' : '' }}" href="{{ route('mes.dashboard') }}">
                        <i class="fa-solid fa-gauge-high"></i> 工作台
                    </a>
                @endif

                @if ($showFloor)
                    <div class="grp">现场作业</div>
                    @if ($perm('report.create'))
                        <a class="{{ request()->routeIs('mes.my-tasks.*') ? 'on' : '' }}" href="{{ route('mes.my-tasks.index') }}">
                            <i class="fa-solid fa-person-digging"></i> 移动报工
                        </a>
                    @endif
                    @if ($perm('report.create') || $canIssue || $canReceipt)
                        <a class="{{ request()->routeIs('mes.scan.*') ? 'on' : '' }}" href="{{ route('mes.scan.index') }}">
                            <i class="fa-solid fa-qrcode"></i> 扫码采集
                        </a>
                    @endif
                    @if ($canAndon)
                        <a class="{{ request()->routeIs('mes.andon.*') ? 'on' : '' }}" href="{{ route('mes.andon.index') }}">
                            <i class="fa-solid fa-tower-broadcast"></i> 安灯看板
                        </a>
                    @endif
                    @if ($canWorkOrder)
                        <a class="{{ request()->routeIs('mes.work-orders.*') ? 'on' : '' }}" href="{{ route('mes.work-orders.index') }}">
                            <i class="fa-solid fa-clipboard-list"></i> 工单
                        </a>
                    @endif
                    @if ($canWip)
                        <a class="{{ request()->routeIs('mes.wip.*') ? 'on' : '' }}" href="{{ route('mes.wip.index') }}">
                            <i class="fa-solid fa-layer-group"></i> 在制品 WIP
                        </a>
                    @endif
                    @if ($canOrg)
                        <a class="{{ request()->routeIs('mes.organization.*') ? 'on' : '' }}" href="{{ route('mes.organization.index') }}">
                            <i class="fa-solid fa-sitemap"></i> 多工厂组织
                        </a>
                    @endif
                    @if ($canShift)
                        <a class="{{ request()->routeIs('mes.shifts.schedule.*') ? 'on' : '' }}" href="{{ route('mes.shifts.schedule.index') }}">
                            <i class="fa-solid fa-calendar-check"></i> 排班表
                        </a>
                        <a class="{{ request()->routeIs('mes.shifts.handovers.*') ? 'on' : '' }}" href="{{ route('mes.shifts.handovers.index') }}">
                            <i class="fa-solid fa-right-left"></i> 交接班
                        </a>
                    @endif
                    @if ($canSchedule)
                        <a class="{{ request()->routeIs('mes.aps.*') ? 'on' : '' }}" href="{{ route('mes.aps.index') }}">
                            <i class="fa-solid fa-calendar-days"></i> 排产计划
                        </a>
                    @endif
                    @if (! $isOperator && $canReportLog)
                        <a class="{{ request()->routeIs('mes.reports.index') ? 'on' : '' }}" href="{{ route('mes.reports.index') }}">
                            <i class="fa-solid fa-clock-rotate-left"></i> 报工记录
                        </a>
                    @endif
                    @if ($canIssue)
                        <a class="{{ request()->routeIs('mes.issues.*') ? 'on' : '' }}" href="{{ route('mes.issues.index') }}">
                            <i class="fa-solid fa-boxes-stacked"></i> 领料发料
                        </a>
                    @endif
                    @if ($canReceipt)
                        <a class="{{ request()->routeIs('mes.receipts.*', 'mes.work-orders.receipts.*') ? 'on' : '' }}" href="{{ route('mes.receipts.index') }}">
                            <i class="fa-solid fa-warehouse"></i> 完工入库
                        </a>
                    @endif
                    @if ($canTrace)
                        <a class="{{ request()->routeIs('mes.trace.*') ? 'on' : '' }}" href="{{ route('mes.trace.index') }}">
                            <i class="fa-solid fa-barcode"></i> 批次追溯
                        </a>
                    @endif
                    @if ($canRecall)
                        <a class="{{ request()->routeIs('mes.recalls.*') ? 'on' : '' }}" href="{{ route('mes.recalls.index') }}">
                            <i class="fa-solid fa-bullhorn"></i> 召回演练
                        </a>
                    @endif
                    @if ($canSop)
                        <a class="{{ request()->routeIs('mes.sop.*') ? 'on' : '' }}" href="{{ route('mes.sop.index') }}">
                            <i class="fa-solid fa-book-open"></i> 工艺文件 SOP
                        </a>
                    @endif
                    @if (! $isOperator && $canDoc)
                        <a class="{{ request()->routeIs('mes.documents.*') ? 'on' : '' }}" href="{{ route('mes.documents.index') }}">
                            <i class="fa-solid fa-file-shield"></i> 文档受控
                        </a>
                    @endif
                    @if (! $isOperator && $canKanban)
                        <a class="{{ request()->routeIs('mes.kanban') ? 'on' : '' }}" href="{{ route('mes.kanban') }}">
                            <i class="fa-solid fa-tv"></i> 车间看板
                        </a>
                    @endif
                @endif

                @if ($showReport)
                    <div class="grp">岗位报表</div>
                    @if ($canOutput)
                        <a class="{{ request()->routeIs('mes.reports.output') ? 'on' : '' }}" href="{{ route('mes.reports.output') }}">
                            <i class="fa-solid fa-chart-column"></i> 产量趋势
                        </a>
                    @endif
                    @if ($canYield)
                        <a class="{{ request()->routeIs('mes.reports.yield') ? 'on' : '' }}" href="{{ route('mes.reports.yield') }}">
                            <i class="fa-solid fa-percent"></i> 良率分析
                        </a>
                    @endif
                    @if ($canLabor)
                        <a class="{{ request()->routeIs('mes.reports.labor') ? 'on' : '' }}" href="{{ route('mes.reports.labor') }}">
                            <i class="fa-solid fa-gauge-simple-high"></i> 工时效率
                        </a>
                    @endif
                    @if ($canOee)
                        <a class="{{ request()->routeIs('mes.reports.oee') ? 'on' : '' }}" href="{{ route('mes.reports.oee') }}">
                            <i class="fa-solid fa-gauge"></i> OEE
                        </a>
                    @endif
                @endif

                @if ($canCost)
                    <div class="grp">成本核算</div>
                    <a class="{{ request()->routeIs('mes.cost.*') ? 'on' : '' }}" href="{{ route('mes.cost.index') }}">
                        <i class="fa-solid fa-coins"></i> 工单成本
                    </a>
                @endif

                @if (! $isOperator && $canMaster)
                    <div class="grp">生产主数据</div>
                    <a class="{{ request()->routeIs('mes.master.materials.*') ? 'on' : '' }}" href="{{ route('mes.master.materials.index') }}">
                        <i class="fa-solid fa-boxes-stacked"></i> 物料
                    </a>
                    <a class="{{ request()->routeIs('mes.master.boms.*') ? 'on' : '' }}" href="{{ route('mes.master.boms.index') }}">
                        <i class="fa-solid fa-sitemap"></i> BOM
                    </a>
                    <a class="{{ request()->routeIs('mes.master.ecns.*') ? 'on' : '' }}" href="{{ route('mes.master.ecns.index') }}">
                        <i class="fa-solid fa-file-signature"></i> 工程变更 ECN
                    </a>
                    <a class="{{ request()->routeIs('mes.master.routings.*') ? 'on' : '' }}" href="{{ route('mes.master.routings.index') }}">
                        <i class="fa-solid fa-route"></i> 工艺路线
                    </a>
                    <a class="{{ request()->routeIs('mes.master.work-centers.*') ? 'on' : '' }}" href="{{ route('mes.master.work-centers.index') }}">
                        <i class="fa-solid fa-industry"></i> 工作中心
                    </a>
                    <a class="{{ request()->routeIs('mes.master.shifts.*') ? 'on' : '' }}" href="{{ route('mes.master.shifts.index') }}">
                        <i class="fa-solid fa-clock"></i> 班次
                    </a>
                @endif

                @if (! $isOperator && $canTooling)
                    <div class="grp">工装与量具</div>
                    <a class="{{ request()->routeIs('mes.master.toolings.*') ? 'on' : '' }}" href="{{ route('mes.master.toolings.index') }}">
                        <i class="fa-solid fa-screwdriver-wrench"></i> 工装量具
                    </a>
                @endif

                @if (! $isOperator && $canSkill)
                    <div class="grp">人员资质</div>
                    <a class="{{ request()->routeIs('mes.master.skills.*') ? 'on' : '' }}" href="{{ route('mes.master.skills.index') }}">
                        <i class="fa-solid fa-user-graduate"></i> 技能矩阵
                    </a>
                @endif

                @if (! $isOperator && ($canQuality || $canEquip || $canEnergy))
                    <div class="grp">质量与设备</div>
                @endif
                @if (! $isOperator && $canQuality)
                    <a class="{{ request()->routeIs('mes.quality.inspections.*') ? 'on' : '' }}" href="{{ route('mes.quality.inspections.index') }}">
                        <i class="fa-solid fa-clipboard-check"></i> 检验单
                    </a>
                    <a class="{{ request()->routeIs('mes.quality.spc.*') ? 'on' : '' }}" href="{{ route('mes.quality.spc.index') }}">
                        <i class="fa-solid fa-chart-line"></i> SPC 统计过程控制
                    </a>
                    <a class="{{ request()->routeIs('mes.quality.templates.*') ? 'on' : '' }}" href="{{ route('mes.quality.templates.index') }}">
                        <i class="fa-solid fa-list-check"></i> 检验模板
                    </a>
                    <a class="{{ request()->routeIs('mes.quality.sampling.*') ? 'on' : '' }}" href="{{ route('mes.quality.sampling.index') }}">
                        <i class="fa-solid fa-vial"></i> AQL 抽样方案
                    </a>
                    <a class="{{ request()->routeIs('mes.quality.defects.*') ? 'on' : '' }}" href="{{ route('mes.quality.defects.index') }}">
                        <i class="fa-solid fa-triangle-exclamation"></i> 不良记录
                    </a>
                    <a class="{{ request()->routeIs('mes.quality.quarantines.*') ? 'on' : '' }}" href="{{ route('mes.quality.quarantines.index') }}">
                        <i class="fa-solid fa-box-archive"></i> 不合格品隔离
                    </a>
                    <a class="{{ request()->routeIs('mes.quality.mrb.*') ? 'on' : '' }}" href="{{ route('mes.quality.mrb.index') }}">
                        <i class="fa-solid fa-users-rectangle"></i> MRB 评审
                    </a>
                @endif
                @if (! $isOperator && $canEquip)
                    <a class="{{ request()->routeIs('mes.equipment.*') ? 'on' : '' }}" href="{{ route('mes.equipment.index') }}">
                        <i class="fa-solid fa-screwdriver-wrench"></i> 设备
                    </a>
                    <a class="{{ request()->routeIs('mes.equipment.reliability') ? 'on' : '' }}" href="{{ route('mes.equipment.reliability') }}">
                        <i class="fa-solid fa-heart-pulse"></i> 设备可靠性
                    </a>
                    <a class="{{ request()->routeIs('mes.equipment.predictive') ? 'on' : '' }}" href="{{ route('mes.equipment.predictive') }}">
                        <i class="fa-solid fa-chart-line"></i> 预测性维护
                    </a>
                    <a class="{{ request()->routeIs('mes.maintenance.*') ? 'on' : '' }}" href="{{ route('mes.maintenance.plans') }}">
                        <i class="fa-solid fa-calendar-check"></i> 保养计划
                    </a>
                @endif
                @if (! $isOperator && $canEnergy)
                    <a class="{{ request()->routeIs('mes.energy.*') ? 'on' : '' }}" href="{{ route('mes.energy.index') }}">
                        <i class="fa-solid fa-bolt"></i> 能源与环境
                    </a>
                @endif

                @if ($canImport)
                    <div class="grp">数据导入</div>
                    <a class="{{ request()->routeIs('mes.import.*') ? 'on' : '' }}" href="{{ route('mes.import.index') }}">
                        <i class="fa-solid fa-file-import"></i> Excel 导入
                    </a>
                @endif
            @endunless

            <div class="grp">共享功能</div>
            @if (! $isOperator)
                <a class="{{ request()->routeIs('mes.shared.chat') || request()->routeIs('mes.office.chat.*') ? 'on' : '' }}" href="{{ route('mes.shared.chat') }}">
                    <i class="fa-solid fa-comments"></i> 站内聊天
                </a>
            @endif
            @php($mesUnread = \App\Modules\Mes\Http\Controllers\OfficeController::unreadCount())
            <a class="{{ request()->routeIs('mes.office.notifications*') ? 'on' : '' }}" href="{{ route('mes.office.notifications') }}">
                <i class="fa-regular fa-bell"></i> 消息通知
                @if ($mesUnread > 0)
                    <span class="badge text-bg-danger">{{ $mesUnread > 99 ? '99+' : $mesUnread }}</span>
                @endif
            </a>
            <a class="{{ request()->routeIs('mes.ai.chat') || request()->routeIs('mes.ai.notice') ? 'on' : '' }}" href="{{ route('mes.ai.welcome') }}">
                <i class="fa-solid fa-robot"></i> AI 助手
            </a>
            @if (! $isOperator && $canAi)
                <a class="{{ request()->routeIs('mes.ai.assist.*') ? 'on' : '' }}" href="{{ route('mes.ai.assist.index') }}">
                    <i class="fa-solid fa-wand-magic-sparkles"></i> AI 辅助中心
                </a>
            @endif
            @if (! $isOperator)
                <a class="{{ request()->routeIs('mes.wecom.guide') ? 'on' : '' }}" href="{{ route('mes.wecom.guide') }}">
                    <i class="fa-brands fa-weixin"></i> 企业微信
                </a>
            @endif

            @if ($isAdmin)
                <div class="grp">后台管理 · 账号与组织</div>
                <a class="{{ request()->routeIs('mes.system.users.*') ? 'on' : '' }}" href="{{ route('mes.system.users.index') }}">
                    <i class="fa-solid fa-users"></i> 用户管理
                </a>
                <a class="{{ request()->routeIs('mes.system.delegations.*') ? 'on' : '' }}" href="{{ route('mes.system.delegations.index') }}">
                    <i class="fa-solid fa-user-clock"></i> 代理管理
                </a>
                <a class="{{ request()->routeIs('mes.system.positions.*') ? 'on' : '' }}" href="{{ route('mes.system.positions.index') }}">
                    <i class="fa-solid fa-id-badge"></i> 岗位管理
                </a>
                <a class="{{ request()->routeIs('mes.system.roles.*') ? 'on' : '' }}" href="{{ route('mes.system.roles.index') }}">
                    <i class="fa-solid fa-key"></i> 角色权限
                </a>
                <a class="{{ request()->routeIs('mes.system.departments.*') ? 'on' : '' }}" href="{{ route('mes.system.departments.index') }}">
                    <i class="fa-solid fa-sitemap"></i> 部门管理
                </a>
                <a class="{{ request()->routeIs('mes.admin.statuses') ? 'on' : '' }}" href="{{ route('mes.admin.statuses') }}">
                    <i class="fa-solid fa-toggle-on"></i> 状态管理
                </a>

                <div class="grp">基础数据设置</div>
                <a class="{{ request()->routeIs('mes.admin.ai-setup') ? 'on' : '' }}" href="{{ route('mes.admin.ai-setup') }}">
                    <i class="fa-solid fa-robot"></i> AI 开通引导与设置
                </a>
                <a class="{{ request()->routeIs('mes.wecom.settings') ? 'on' : '' }}" href="{{ route('mes.wecom.settings') }}">
                    <i class="fa-brands fa-weixin"></i> 企业微信设置
                </a>
                <a class="{{ request()->routeIs('mes.admin.payment-setup') ? 'on' : '' }}" href="{{ route('mes.admin.payment-setup') }}">
                    <i class="fa-solid fa-plug-circle-check"></i> 微信/支付宝接入引导
                </a>
                <a class="{{ request()->routeIs('mes.admin.base-data') ? 'on' : '' }}" href="{{ route('mes.admin.base-data') }}">
                    <i class="fa-solid fa-database"></i> 系统必备基础数据
                </a>

                <div class="grp">运维与数据库维护</div>
                <a class="{{ request()->routeIs('mes.admin.monitor') ? 'on' : '' }}" href="{{ route('mes.admin.monitor') }}">
                    <i class="fa-solid fa-tower-broadcast"></i> 定时任务与队列
                </a>
                <a class="{{ request()->routeIs('mes.admin.audit-logs') ? 'on' : '' }}" href="{{ route('mes.admin.audit-logs') }}">
                    <i class="fa-solid fa-list-check"></i> 审计日志
                </a>
                <a class="{{ request()->routeIs('mes.admin.backup') ? 'on' : '' }}" href="{{ route('mes.admin.backup') }}">
                    <i class="fa-solid fa-database"></i> 数据库备份与恢复
                </a>
                <a class="{{ request()->routeIs('mes.admin.purge') ? 'on' : '' }}" href="{{ route('mes.admin.purge') }}">
                    <i class="fa-solid fa-broom"></i> 垃圾数据清理
                </a>
                <a class="{{ request()->routeIs('mes.admin.trash') ? 'on' : '' }}" href="{{ route('mes.admin.trash') }}">
                    <i class="fa-solid fa-trash-can"></i> 回收站管理
                </a>
                <a class="{{ request()->routeIs('mes.admin.integrations') ? 'on' : '' }}" href="{{ route('mes.admin.integrations') }}">
                    <i class="fa-solid fa-plug-circle-bolt"></i> 系统集成接口
                </a>
            @endif
        </nav>
    </aside>

    <div class="mes-main">
        <div class="mes-topbar">
            <div>
                <div class="ttl">@yield('title', '工作台')</div>
                <div class="sub">@yield('sub', '演示环境')</div>
            </div>
            <div class="who">
                @if ($canOrg)
                    <a class="d-none d-md-inline text-decoration-none" href="{{ route('mes.organization.index') }}" title="多工厂组织">
                        <i class="fa-solid fa-sitemap me-1"></i>{{ $orgScope->label() }}
                    </a>
                @endif
                <span class="d-none d-md-inline">当前班次：<b>{{ $currentShiftName }}</b></span>
                @if ($roleNames->count() > 1)
                    <span class="badge text-bg-primary" title="附加角色">+{{ $roleNames->count() - 1 }} 角色</span>
                @endif
                @foreach ($activeDelegations as $delegation)
                    <span class="badge text-bg-warning" title="{{ $delegation->reason }}">代 {{ $delegation->role_name }}</span>
                @endforeach
                <div class="dropdown user-menu">
                    <button class="mes-user-toggle dropdown-toggle d-flex align-items-center gap-2"
                            type="button" id="mesUserMenu" data-bs-toggle="dropdown"
                            aria-expanded="false" aria-label="用户中心">
                        <span class="mes-avatar">{{ $me?->initials() ?? '?' }}</span>
                        <span class="user-meta d-none d-sm-flex flex-column text-start">
                            <span class="user-name">{{ $me?->name ?? '未登录' }}</span>
                            <span class="user-role">{{ $me?->roleLabel() ?? '' }}</span>
                        </span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="mesUserMenu">
                        <li>
                            <a class="dropdown-item" href="{{ route('mes.profile.edit') }}">
                                <i class="fa-solid fa-user me-2"></i>个人资料
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="{{ route('mes.password.show') }}">
                                <i class="fa-solid fa-key me-2"></i>修改密码
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form method="post" action="{{ route('mes.logout') }}" onsubmit="return confirm('确定退出登录？')">
                                @csrf
                                <button type="submit" class="dropdown-item">
                                    <i class="fa-solid fa-right-from-bracket me-2"></i>退出登录
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="mes-content">
            @if (session('status'))
                <div class="alert alert-success py-2">{{ session('status') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger py-2">{{ session('error') }}</div>
            @endif
            @if (isset($errors) && $errors->any())
                <div class="alert alert-danger py-2">
                    @foreach ($errors->all() as $msg)
                        <div>{{ $msg }}</div>
                    @endforeach
                </div>
            @endif

            @yield('content')
        </div>
    </div>
</div>

<script src="{{ asset('assets/mes/vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('assets/mes/table-pagination.js') }}?v=20261204"></script>
@stack('scripts')
</body>
</html>
