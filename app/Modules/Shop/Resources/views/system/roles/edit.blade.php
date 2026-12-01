@extends('shop::layouts.app')

@section('title', '角色权限配置')
@section('heading', '角色权限配置')

@section('content')
    @php
        $moduleLabels = [
            'admin' => '后台管理',
            'shared' => '通用共享',
            'dashboard' => '工作台',
            'pos' => 'POS 收银',
            'sales' => '销售管理',
            'warehouse' => '仓储管理',
            'purchase' => '采购管理',
            'finance' => '财务会计',
            'report' => '报表中心',
            'audit' => '审计监督',
        ];
        $assignedPermissionIds = old('permission_ids', $role->permissions->pluck('id')->all());
    @endphp

    <div class="d-flex justify-content-between align-items-center mb-3">
        <p class="text-muted mb-0">角色：<strong>{{ $role->name }}</strong>（<code>{{ $role->code }}</code>）</p>
        <a href="{{ route('shop.admin.roles.index') }}" class="btn btn-outline-secondary btn-sm">返回列表</a>
    </div>

    <form method="post" action="{{ route('shop.admin.roles.update', $role) }}" aria-label="角色权限配置表单">
        @csrf
        @method('PATCH')

        <div class="card mb-3">
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="name" class="form-label">角色名称 <span aria-hidden="true">*</span></label>
                        <input type="text" id="name" name="name" class="form-control @error('name') is-invalid @enderror"
                               value="{{ old('name', $role->name) }}" required maxlength="50">
                        @error('name')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="description" class="form-label">说明</label>
                        <input type="text" id="description" name="description"
                               class="form-control @error('description') is-invalid @enderror"
                               value="{{ old('description', $role->description) }}" maxlength="200">
                        @error('description')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>

        @foreach ($permissions as $module => $items)
            <div class="card mb-3">
                <div class="card-header">{{ $moduleLabels[$module] ?? $module }}</div>
                <div class="card-body">
                    <div class="d-flex flex-wrap gap-3">
                        @foreach ($items as $permission)
                            <div class="form-check">
                                <input type="checkbox" id="perm-{{ $permission->id }}" name="permission_ids[]"
                                       value="{{ $permission->id }}" class="form-check-input"
                                       @checked(in_array($permission->id, $assignedPermissionIds, true))>
                                <label class="form-check-label" for="perm-{{ $permission->id }}">
                                    {{ $permission->name }}
                                    <code class="small text-muted ms-1">{{ $permission->code }}</code>
                                </label>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endforeach

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check me-1"></i>保存权限配置</button>
            <a href="{{ route('shop.admin.roles.index') }}" class="btn btn-outline-secondary">取消</a>
        </div>
    </form>
@endsection
