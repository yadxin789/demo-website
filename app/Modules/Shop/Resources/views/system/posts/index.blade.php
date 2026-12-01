@extends('shop::layouts.app')

@section('title', '岗位管理')
@section('heading', '岗位管理')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <p class="text-muted mb-0">共 {{ $posts->count() }} 个岗位</p>
        <a href="{{ route('shop.admin.posts.create') }}" class="btn btn-primary">
            <i class="fa-solid fa-plus me-1"></i>新增岗位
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
                <caption class="visually-hidden">岗位字典列表</caption>
                <thead>
                    <tr>
                        <th scope="col">岗位名称</th>
                        <th scope="col">编码</th>
                        <th scope="col">对应角色</th>
                        <th scope="col">职责说明</th>
                        <th scope="col" class="text-end">排序</th>
                        <th scope="col">状态</th>
                        <th scope="col" class="text-end">操作</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($posts as $post)
                        <tr>
                            <td>{{ $post->name }}</td>
                            <td><code>{{ $post->code }}</code></td>
                            <td>
                                @if ($post->role)
                                    <span class="badge text-bg-secondary">{{ $post->role->name }}</span>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="small">{{ $post->description ?? '—' }}</td>
                            <td class="text-end">{{ $post->sort_order }}</td>
                            <td>
                                @if ($post->status === 'active')
                                    <span class="badge text-bg-success">启用</span>
                                @else
                                    <span class="badge text-bg-secondary">停用</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <a href="{{ route('shop.admin.posts.edit', $post) }}" class="btn btn-sm btn-outline-secondary">
                                    <i class="fa-solid fa-pen"></i><span class="visually-hidden">编辑 {{ $post->name }}</span>
                                </a>
                                <form method="post" action="{{ route('shop.admin.posts.destroy', $post) }}" class="d-inline"
                                      onsubmit="return confirm('确定删除岗位 {{ $post->name }} 吗？')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="fa-solid fa-trash"></i><span class="visually-hidden">删除 {{ $post->name }}</span>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">暂无岗位</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
