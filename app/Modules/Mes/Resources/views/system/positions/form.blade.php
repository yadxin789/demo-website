@extends('mes::layouts.app')

@php
    $isEdit = $mode === 'edit';
@endphp

@section('title', $isEdit ? '系统 · 编辑岗位' : '系统 · 新增岗位')
@section('sub', '维护岗位编码、默认 MES 角色、汇报关系与岗位职责')

@section('content')
    <div class="mes-card" style="max-width:980px">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px">
            <div style="font-weight:600">{{ $isEdit ? '编辑岗位：' . $position->name : '新增岗位' }}</div>
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.system.positions.index') }}">返回列表</a>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger py-2" style="font-size:13px">{{ $errors->first() }}</div>
        @endif

        <form method="post" action="{{ $isEdit ? route('mes.system.positions.update', $position) : route('mes.system.positions.store') }}">
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">岗位名称 <span style="color:#d6336c">*</span></label>
                    <input name="name" class="form-control form-control-sm" value="{{ old('name', $position->name) }}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">岗位编码</label>
                    <input name="code" class="form-control form-control-sm" value="{{ old('code', $position->code) }}" placeholder="如 SMT-OP">
                    <div style="font-size:12px; color:#8a97a8; margin-top:4px">用于账号、报表与组织接口的稳定标识</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">所属部门</label>
                    <select name="department_id" class="form-select form-select-sm">
                        <option value="">不指定部门</option>
                        @foreach ($departments as $d)
                            <option value="{{ $d->id }}" @selected((int) old('department_id', $position->department_id) === $d->id)>{{ $d->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">默认 MES 角色</label>
                    <select name="default_role" class="form-select form-select-sm">
                        <option value="">不指定</option>
                        @foreach ($roles as $key => $label)
                            <option value="{{ $key }}" @selected(old('default_role', $position->default_role) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <div style="font-size:12px; color:#8a97a8; margin-top:4px">新建账号选择该岗位时，可带出默认角色</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">汇报对象</label>
                    <select name="reports_to_position_id" class="form-select form-select-sm">
                        <option value="">无</option>
                        @foreach ($positions as $p)
                            <option value="{{ $p->id }}" @selected((int) old('reports_to_position_id', $position->reports_to_position_id) === $p->id)>{{ $p->name }}{{ $p->department ? '（' . $p->department->name . '）' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">登录 MES</label>
                    <select name="mes_enabled" class="form-select form-select-sm">
                        <option value="1" @selected((bool) old('mes_enabled', $position->mes_enabled ?? true))>启用</option>
                        <option value="0" @selected(! (bool) old('mes_enabled', $position->mes_enabled ?? true))>不启用</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">状态</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="active" @selected(old('status', $position->status ?: 'active') === 'active')>启用</option>
                        <option value="disabled" @selected(old('status', $position->status) === 'disabled')>停用</option>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label">岗位职责 / JD 摘要</label>
                    <textarea name="jd_summary" class="form-control form-control-sm" rows="5" placeholder="用 3–5 条说明该岗位在质量、交付、成本、安全上的职责边界">{{ old('jd_summary', $position->jd_summary) }}</textarea>
                </div>
            </div>

            <div style="margin-top:18px; display:flex; gap:8px">
                <button class="btn btn-sm btn-primary">{{ $isEdit ? '保存' : '创建岗位' }}</button>
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.system.positions.index') }}">取消</a>
            </div>
        </form>
    </div>
@endsection
