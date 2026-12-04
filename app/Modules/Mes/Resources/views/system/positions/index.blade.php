@extends('mes::layouts.app')

@section('title', '系统 · 岗位管理')
@section('sub', '岗位挂在部门下，维护编码、默认角色与汇报关系')

@section('content')
    <div class="mes-kpis">
        <div class="mes-kpi">
            <div class="lbl">岗位数</div>
            <div class="num">{{ $positions->count() }}</div>
            <div class="hint">个</div>
        </div>
        <div class="mes-kpi ok">
            <div class="lbl">启用中</div>
            <div class="num">{{ $positions->where('status', 'active')->count() }}</div>
            <div class="hint">可用</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">已占用</div>
            <div class="num">{{ $positions->sum('users_count') }}</div>
            <div class="hint">人</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">覆盖部门</div>
            <div class="num">{{ $positions->pluck('department_id')->filter()->unique()->count() }}</div>
            <div class="hint">个</div>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success py-2" style="font-size:13px">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger py-2" style="font-size:13px">{{ $errors->first() }}</div>
    @endif

    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px">
            <div style="font-weight:600">岗位列表</div>
            <a class="btn btn-sm btn-primary" href="{{ route('mes.system.positions.create') }}">+ 新增岗位</a>
        </div>

        <table class="mes-table" style="font-size:13px">
            <thead>
            <tr>
                <th>岗位 / 编码</th>
                <th>所属部门</th>
                <th>默认角色 / MES</th>
                <th>汇报对象</th>
                <th>在岗</th>
                <th>状态</th>
                <th style="width:170px">操作</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($positions as $p)
                <tr>
                    <td>
                        <b>{{ $p->name }}</b>
                        <div style="font-family:ui-monospace,Consolas,monospace; font-size:11px; color:#8a97a8">{{ $p->code ?: '未编码' }}</div>
                    </td>
                    <td style="color:#6b7a90">{{ $p->department?->name ?? '—' }}</td>
                    <td style="color:#6b7a90">
                        {{ $p->default_role ? ($roles[$p->default_role] ?? $p->default_role) : '—' }}
                        <span class="mes-badge {{ $p->mes_enabled ? 'b-done' : 'b-draft' }}" style="margin-left:4px">{{ $p->mes_enabled ? 'MES' : '非 MES' }}</span>
                    </td>
                    <td style="color:#6b7a90">{{ $p->reportsTo?->name ?? '—' }}</td>
                    <td>{{ $p->users_count }}</td>
                    <td><span class="mes-badge {{ $p->status === 'active' ? 'b-done' : 'b-bad' }}">{{ $p->status === 'active' ? '启用' : '停用' }}</span></td>
                    <td>
                        <div style="display:flex; gap:6px">
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('mes.system.positions.edit', $p) }}">编辑</a>
                            <form method="post" action="{{ route('mes.system.positions.destroy', $p) }}" onsubmit="return confirm('删除岗位 {{ $p->name }}？')">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger">删除</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><div class="mes-empty">还没有岗位，先新增一个。</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
