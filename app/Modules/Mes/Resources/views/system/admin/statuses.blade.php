@extends('mes::layouts.app')

@section('title', '后台 · 状态管理')
@section('sub', '账号启停状态字典与当前账号状态；停用账号保留记录但禁止登录')

@section('content')
    <div class="mes-card mb-3">
        <div style="font-weight:600; margin-bottom:12px">状态字典</div>
        <div class="row">
            @foreach ($statuses as $code => [$label, $desc])
                <div class="col-md-6 mb-2">
                    <div class="border rounded p-3">
                        <div class="fw-semibold">
                            <span class="badge {{ $code === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $label }}</span>
                            <span class="text-muted ms-2" style="font-size:12px">{{ $code }}</span>
                        </div>
                        <div class="text-muted small mt-1">{{ $desc }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px">
            <div style="font-weight:600">账号状态</div>
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.system.users.index') }}">返回用户管理</a>
        </div>

        <table class="mes-table table mb-0">
            <thead>
            <tr>
                <th>姓名</th>
                <th>账号</th>
                <th>角色</th>
                <th>部门 / 岗位</th>
                <th>状态</th>
                <th>最近登录</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @foreach ($users as $user)
                <tr>
                    <td>{{ $user->name }}</td>
                    <td>{{ $user->username }}</td>
                    <td>{{ $user->roleLabel() }}</td>
                    <td>{{ $user->department?->name ?? '—' }} / {{ $user->position?->name ?? '—' }}</td>
                    <td>
                        <span class="badge {{ $user->status === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">
                            {{ $user->status === 'active' ? '启用' : '停用' }}
                        </span>
                    </td>
                    <td>{{ optional($user->last_login_at)->format('Y-m-d H:i') ?? '—' }}</td>
                    <td><a href="{{ route('mes.system.users.edit', $user) }}">编辑账号</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
