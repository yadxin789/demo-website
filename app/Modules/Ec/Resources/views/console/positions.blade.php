@extends('ec::layouts.app')

@section('title', '岗位管理')

@section('content')
<h1 class="mb-4">岗位管理</h1>

<a class="btn btn-primary mb-3" data-bs-toggle="collapse" href="#positionCreate" role="button" aria-expanded="false">
    添加岗位
</a>

<div class="collapse mb-3" id="positionCreate">
    <div class="card">
        <div class="card-header">新增岗位</div>
        <form class="card-body" method="POST" action="{{ $consoleBase }}/positions">
            @csrf
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label small mb-1">岗位名称</label>
                    <input type="text" name="name" class="form-control form-control-sm" required maxlength="64" placeholder="如：订单履约专员">
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">岗位编码</label>
                    <input type="text" name="code" class="form-control form-control-sm" maxlength="32" placeholder="如：P-FULFILL">
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">所属部门</label>
                    <select name="department_id" class="form-select form-select-sm">
                        <option value="">未指定</option>
                        @foreach ($departments as $dept)
                            <option value="{{ $dept['id'] }}">{{ $dept['name'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button class="btn btn-sm btn-primary" @disabled(! $hasTable)>创建岗位</button>
                </div>
            </div>
        </form>
    </div>
</div>

@if (! $hasTable)
    <div class="alert alert-light border text-muted small">该产品尚未建立岗位表，请先在数据库迁移中启用组织架构。</div>
@else
    <table class="table table-striped">
        <thead>
            <tr>
                <th>名称</th>
                <th>编码</th>
                <th>部门</th>
                <th>状态</th>
                <th>操作</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($positions as $p)
                @php
                    $active = in_array((string) $p['status'], ['1', 'active'], true);
                @endphp
                <tr>
                    <td>{{ $p['name'] }}</td>
                    <td class="font-monospace small">{{ $p['code'] ?: '—' }}</td>
                    <td>{{ $p['department'] }}</td>
                    <td>
                        @if ($active)
                            <span class="badge bg-success">启用</span>
                        @else
                            <span class="badge bg-secondary">停用</span>
                        @endif
                    </td>
                    <td>
                        <form method="POST" action="{{ $consoleBase }}/positions/{{ $p['id'] }}" class="d-inline">
                            @csrf
                            <input type="hidden" name="active" value="{{ $active ? 0 : 1 }}">
                            <button class="btn btn-sm {{ $active ? 'btn-danger' : 'btn-success' }}">
                                {{ $active ? '停用' : '启用' }}
                            </button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-4">暂无岗位</td></tr>
            @endforelse
        </tbody>
    </table>
@endif
@endsection
