@extends('shop::layouts.app')

@section('title', '状态管理')
@section('heading', '状态管理')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <p class="text-muted mb-0">共 {{ $statuses->count() }} 个状态项</p>
        <a href="{{ route('shop.admin.statuses.create') }}" class="btn btn-primary">
            <i class="fa-solid fa-plus me-1"></i>新增状态
        </a>
    </div>

    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
    @endif

    @php
        $groupLabels = ['user' => '账号状态', 'order' => '单据状态', 'document' => '凭证状态'];
    @endphp

    <div class="card p-0">
        <div class="table-wrapper">
            <table class="table table-hover mb-0">
                <caption class="visually-hidden">状态字典列表</caption>
                <thead>
                    <tr>
                        <th scope="col">分组</th>
                        <th scope="col">状态名称</th>
                        <th scope="col">编码</th>
                        <th scope="col">说明</th>
                        <th scope="col" class="text-end">排序</th>
                        <th scope="col">状态</th>
                        <th scope="col" class="text-end">操作</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($statuses as $status)
                        <tr>
                            <td>{{ $groupLabels[$status->group] ?? $status->group }}</td>
                            <td>{{ $status->name }}</td>
                            <td><code>{{ $status->code }}</code></td>
                            <td class="small">{{ $status->description ?? '—' }}</td>
                            <td class="text-end">{{ $status->sort_order }}</td>
                            <td>
                                @if ($status->status === 'active')
                                    <span class="badge text-bg-success">启用</span>
                                @else
                                    <span class="badge text-bg-secondary">停用</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <a href="{{ route('shop.admin.statuses.edit', $status) }}" class="btn btn-sm btn-outline-secondary">
                                    <i class="fa-solid fa-pen"></i><span class="visually-hidden">编辑 {{ $status->name }}</span>
                                </a>
                                <form method="post" action="{{ route('shop.admin.statuses.destroy', $status) }}" class="d-inline"
                                      onsubmit="return confirm('确定删除状态项 {{ $status->name }} 吗？')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="fa-solid fa-trash"></i><span class="visually-hidden">删除 {{ $status->name }}</span>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">暂无状态项</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
