@extends('ec::layouts.app')

@section('title', '角色管理')

@section('content')
<h1 class="mb-4">角色管理</h1>

<div class="text-muted small mb-3">角色由岗位派生，决定前台可见范围；本页只做核对，不做跨岗位授权变更。</div>

@php
    $roleLabels = \App\Modules\Ec\Database\Seeders\RoleSeeder::ROLES;
@endphp

<table class="table table-striped">
    <thead>
        <tr>
            <th>名称</th>
            <th>编码</th>
            <th>成员数</th>
            <th>权限点</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($roles as $r)
            <tr>
                <td>{{ $roleLabels[$r['code']] ?? $r['name'] }}</td>
                <td class="font-monospace small">{{ $r['code'] }}</td>
                <td>{{ $r['users'] }}</td>
                <td>{{ $r['permissions'] }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="text-center text-muted py-4">暂无角色</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
