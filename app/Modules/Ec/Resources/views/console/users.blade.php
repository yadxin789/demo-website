@extends('ec::layouts.app')

@section('title', '用户管理')

@section('content')
<h1 class="mb-4">用户管理</h1>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div class="text-muted small">共 {{ count($users) }} 个账号，岗位决定角色与可见范围</div>
    <form class="d-flex gap-2" method="GET" action="{{ $consoleBase }}/users">
        <input type="search" name="q" value="{{ $keyword }}" class="form-control form-control-sm"
               placeholder="姓名 / 账号 / 邮箱" style="width:220px;">
        <button class="btn btn-sm btn-outline-secondary">搜索</button>
        @if ($keyword !== '')
            <a class="btn btn-sm btn-link" href="{{ $consoleBase }}/users">清除</a>
        @endif
    </form>
</div>

<table class="table table-striped">
    <thead>
        <tr>
            <th>用户名</th>
            <th>姓名</th>
            <th>部门</th>
            <th>岗位</th>
            <th>角色</th>
            <th>状态</th>
            <th>操作</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($users as $u)
            <tr>
                <td class="font-monospace small">{{ $u['account'] ?: '—' }}</td>
                <td>{{ $u['name'] ?: '—' }}</td>
                <td>{{ $u['department'] }}</td>
                <td>{{ $u['position'] }}</td>
                <td>{{ $u['role'] }}</td>
                <td>{{ $u['active'] ? '启用' : '禁用' }}</td>
                <td>
                    <a href="{{ $consoleBase }}/users/{{ $u['id'] }}/edit" class="btn btn-sm btn-primary">编辑</a>
                    <form method="POST" action="{{ $consoleBase }}/users/{{ $u['id'] }}/status" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-sm {{ $u['active'] ? 'btn-danger' : 'btn-success' }}">
                            {{ $u['active'] ? '停用' : '启用' }}
                        </button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-center text-muted py-4">没有匹配的账号</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
