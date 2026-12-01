@extends('shop::layouts.app')

@section('title', '角色管理')
@section('heading', '角色管理')

@section('content')
    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
    @endif

    <div class="card p-0">
        <div class="table-wrapper">
            <table class="table table-hover mb-0">
                <caption class="visually-hidden">角色列表</caption>
                <thead>
                    <tr>
                        <th scope="col">角色名称</th>
                        <th scope="col">编码</th>
                        <th scope="col">说明</th>
                        <th scope="col" class="text-end">权限数</th>
                        <th scope="col" class="text-end">账号数</th>
                        <th scope="col" class="text-end">操作</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($roles as $role)
                        <tr>
                            <td>{{ $role->name }}</td>
                            <td><code>{{ $role->code }}</code></td>
                            <td class="small">{{ $role->description ?? '—' }}</td>
                            <td class="text-end">{{ $role->permissions_count }}</td>
                            <td class="text-end">{{ $role->users_count }}</td>
                            <td class="text-end">
                                <a href="{{ route('shop.admin.roles.edit', $role) }}" class="btn btn-sm btn-outline-secondary">
                                    <i class="fa-solid fa-key"></i><span class="visually-hidden">配置 {{ $role->name }} 权限</span>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">暂无角色</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
