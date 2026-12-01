@extends('shop::layouts.app')

@section('title', '用户管理')
@section('heading', '用户管理')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <p class="text-muted mb-0">共 {{ $users->count() }} 个账号</p>
        <a href="{{ route('shop.admin.users.create') }}" class="btn btn-primary">
            <i class="fa-solid fa-plus me-1"></i>新增账号
        </a>
    </div>

    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
    @endif

    <div class="card p-0">
        <div class="table-wrapper">
            <table class="table table-hover mb-0">
                <caption class="visually-hidden">账号列表</caption>
                <thead>
                    <tr>
                        <th scope="col">姓名 / 账号</th>
                        <th scope="col">岗位</th>
                        <th scope="col">角色</th>
                        <th scope="col">状态</th>
                        <th scope="col">最近登录</th>
                        <th scope="col" class="text-end">操作</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr>
                            <td>
                                <div>{{ $user->name }}</div>
                                <div class="small text-muted">{{ $user->username }}</div>
                            </td>
                            <td>{{ $user->post?->name ?? '—' }}</td>
                            <td>
                                @forelse ($user->roles as $role)
                                    <span class="badge text-bg-secondary me-1">{{ $role->name }}</span>
                                @empty
                                    <span class="text-muted">未分配</span>
                                @endforelse
                            </td>
                            <td>
                                @if ($user->status === 'active')
                                    <span class="badge text-bg-success">启用</span>
                                @else
                                    <span class="badge text-bg-secondary">停用</span>
                                @endif
                            </td>
                            <td class="small text-muted">{{ optional($user->last_login_at)->format('Y-m-d H:i') ?? '—' }}</td>
                            <td class="text-end">
                                <a href="{{ route('shop.admin.users.edit', $user) }}" class="btn btn-sm btn-outline-secondary">
                                    <i class="fa-solid fa-pen"></i><span class="visually-hidden">编辑 {{ $user->name }}</span>
                                </a>
                                <form method="post" action="{{ route('shop.admin.users.destroy', $user) }}" class="d-inline"
                                      onsubmit="return confirm('确定删除账号 {{ $user->name }} 吗？')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="fa-solid fa-trash"></i><span class="visually-hidden">删除 {{ $user->name }}</span>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">暂无账号</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
