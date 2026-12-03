@extends('mes::layouts.app')

@section('title', '工程变更 ECN')
@section('sub', 'BOM / 工艺版本变更 · 评审 → 审批 → 生效，旧版本自动归档')

@php
    $me = auth('mes')->user();
    $canManage = $me && $me->hasPermissionTo('master.manage', 'mes');
    $statusBadge = ['draft' => 'b-draft', 'reviewing' => 'b-progress', 'approved' => 'b-released', 'applied' => 'b-done', 'rejected' => 'b-bad'];
@endphp

@section('content')
    <div class="mes-kpis">
        <div class="mes-kpi">
            <div class="lbl">变更单总数</div>
            <div class="num">{{ $stat['total'] }}</div>
            <div class="hint">含草稿、评审、已生效</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">评审中</div>
            <div class="num" style="color:#b36b00">{{ $stat['reviewing'] }}</div>
            <div class="hint">等待审批</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">已审批待生效</div>
            <div class="num" style="color:#1c5fd0">{{ $stat['approved'] }}</div>
            <div class="hint">到生效日点「生效」</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">已生效</div>
            <div class="num" style="color:#227a39">{{ $stat['applied'] }}</div>
            <div class="hint">已生成新版本</div>
        </div>
    </div>

    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; margin-bottom:14px; flex-wrap:wrap">
            <form method="get" style="display:flex; gap:8px; flex-wrap:wrap">
                <input name="q" value="{{ $q }}" class="form-control form-control-sm" style="width:220px" placeholder="ECN 号 / 标题 / 产品">
                <select name="status" class="form-select form-select-sm" style="width:130px">
                    <option value="">全部状态</option>
                    @foreach (\App\Modules\Mes\Models\Ecn::STATUSES as $key => $label)
                        <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="type" class="form-select form-select-sm" style="width:130px">
                    <option value="">全部类型</option>
                    @foreach (\App\Modules\Mes\Models\Ecn::TYPES as $key => $label)
                        <option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="btn btn-sm btn-outline-secondary">筛选</button>
                <a href="{{ route('mes.master.ecns.index') }}" class="btn btn-sm btn-link">重置</a>
            </form>
            @if ($canManage)
                <a href="{{ route('mes.master.ecns.create') }}" class="btn btn-sm btn-primary">+ 新建变更单</a>
            @endif
        </div>

        <table class="mes-table">
            <thead>
            <tr>
                <th>ECN 号</th>
                <th>标题 / 产品</th>
                <th>类型</th>
                <th>基准版本</th>
                <th class="num">变更行</th>
                <th>申请人</th>
                <th>计划生效</th>
                <th>状态</th>
                <th style="width:70px"></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($ecns as $ecn)
                <tr>
                    <td style="font-family:ui-monospace,Consolas,monospace">
                        <a href="{{ route('mes.master.ecns.show', $ecn) }}" style="color:#0d6efd">{{ $ecn->ecn_no }}</a>
                    </td>
                    <td>
                        {{ $ecn->title }}
                        <div style="color:#8a97a8; font-size:12px">{{ $ecn->product?->code }} · {{ $ecn->product?->name }}</div>
                    </td>
                    <td>{{ $ecn->typeLabel() }}</td>
                    <td style="font-size:12px">
                        @if ($ecn->bom)
                            <div>BOM {{ $ecn->bom->code }} · {{ $ecn->bom->version }}</div>
                        @endif
                        @if ($ecn->routing)
                            <div>工艺 {{ $ecn->routing->code }} · {{ $ecn->routing->version }}</div>
                        @endif
                    </td>
                    <td class="num">{{ $ecn->lines_count }}</td>
                    <td>{{ $ecn->applicant?->name ?? '—' }}</td>
                    <td>{{ $ecn->effective_at?->format('Y-m-d') ?? '—' }}</td>
                    <td><span class="mes-badge {{ $statusBadge[$ecn->status] ?? 'b-draft' }}">{{ $ecn->statusLabel() }}</span></td>
                    <td>
                        <a class="btn btn-sm btn-outline-primary py-0 px-2" href="{{ route('mes.master.ecns.show', $ecn) }}">查看</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" style="text-align:center; color:#8a97a8; padding:30px">还没有工程变更单。</td></tr>
            @endforelse
            </tbody>
        </table>

        <div style="margin-top:12px">{{ $ecns->links() }}</div>
    </div>
@endsection
