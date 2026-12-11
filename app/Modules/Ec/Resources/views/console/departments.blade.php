@extends('ec::layouts.app')

@section('title', '部门管理')

@section('content')
<h1 class="mb-4">部门管理</h1>

<a class="btn btn-primary mb-3" data-bs-toggle="collapse" href="#deptCreate" role="button" aria-expanded="false">
    添加部门
</a>

<div class="collapse mb-3" id="deptCreate">
    <div class="card">
        <div class="card-header">新增部门</div>
        <form class="card-body" method="POST" action="{{ $consoleBase }}/departments">
            @csrf
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label small mb-1">部门名称</label>
                    <input type="text" name="name" class="form-control form-control-sm" required maxlength="64" placeholder="如：电商运营部">
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">部门编码</label>
                    <input type="text" name="code" class="form-control form-control-sm" maxlength="32" placeholder="如：D-EC-OPS">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">排序号</label>
                    <input type="number" name="sort" class="form-control form-control-sm" min="0" value="0">
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button class="btn btn-sm btn-primary" @disabled(! $hasTable)>创建部门</button>
                </div>
            </div>
        </form>
    </div>
</div>

@if (! $hasTable)
    <div class="alert alert-light border text-muted small">该产品尚未建立部门表，请先在数据库迁移中启用组织架构。</div>
@else
    <table class="table table-striped">
        <thead>
            <tr>
                <th>名称</th>
                <th>编码</th>
                <th>排序</th>
                <th>状态</th>
                <th>操作</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($departments as $d)
                @php
                    $active = in_array((string) $d['status'], ['1', 'active'], true);
                @endphp
                <tr>
                    <td>{{ $d['name'] }}</td>
                    <td class="font-monospace small">{{ $d['code'] ?: '—' }}</td>
                    <td>
                        <input type="number" name="sort" value="{{ $d['sort'] }}" min="0"
                               form="deptForm{{ $d['id'] }}" class="form-control form-control-sm" style="width:78px;">
                    </td>
                    <td>
                        <select name="active" form="deptForm{{ $d['id'] }}" class="form-select form-select-sm" style="width:90px;">
                            <option value="1" @selected($active)>启用</option>
                            <option value="0" @selected(! $active)>停用</option>
                        </select>
                    </td>
                    <td>
                        <form id="deptForm{{ $d['id'] }}" method="POST" action="{{ $consoleBase }}/departments/{{ $d['id'] }}" class="d-inline">
                            @csrf
                            <button class="btn btn-sm btn-primary">保存</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-4">暂无部门</td></tr>
            @endforelse
        </tbody>
    </table>
@endif
@endsection
