@extends('mes::layouts.app')

@section('title', '后台 · 垃圾数据清理')
@section('sub', '缓存、编译视图和会话统计；业务历史数据删除需二次确认与审计留痕，本批次不执行物理清理')

@section('content')
    <div class="mes-kpis">
        <div class="mes-kpi">
            <div class="lbl">编译视图</div>
            <div class="num">{{ $compiledViews }}</div>
            <div class="hint">storage/framework/views</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">会话记录</div>
            <div class="num">{{ $sessions }}</div>
            <div class="hint">sessions 表</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">缓存驱动</div>
            <div class="num" style="font-size:18px; line-height:48px">{{ $cacheDriver }}</div>
            <div class="hint">可安全清空</div>
        </div>
    </div>

    <div class="mes-card mt-3">
        <div style="font-weight:600; margin-bottom:12px">可执行清理</div>
        <p class="text-muted small mb-3">
            仅清理应用缓存和 Blade 编译视图；不会删除工单、报工、质检、设备保养、物料或 BOM 等业务记录。
        </p>
        <form method="post" action="{{ route('mes.admin.purge.clear-cache') }}" onsubmit="return confirm('确认清空应用缓存和编译视图吗？业务数据不会被删除。')">
            @csrf
            <button class="btn btn-primary">清空缓存与编译视图</button>
            <a class="btn btn-outline-secondary" href="{{ route('mes.system.users.index') }}">返回后台</a>
        </form>
    </div>

    <div class="mes-card mt-3">
        <div style="font-weight:600; margin-bottom:8px">暂不自动清理的数据</div>
        <ul class="text-muted small mb-0">
            <li>历史工单、工序记录和报工流水：用于追溯、良率和 OEE 分析。</li>
            <li>领料单、完工入库单、检验单和不良记录：属于质量追溯证据。</li>
            <li>设备报修、保养记录和 SOP 版本：用于设备履历与工艺合规。</li>
            <li>会话记录：清理会导致在线用户退出登录，需在维护窗口按策略处理。</li>
        </ul>
    </div>
@endsection
