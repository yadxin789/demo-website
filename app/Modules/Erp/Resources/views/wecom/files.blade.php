@extends('erp::layouts.admin')

@section('title', '企业微信文件收件箱')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <div class="text-muted small">成员通过企业微信发给应用的文件会落到这里，可下载或归档到资料库。</div>
    </div>
    <a class="btn btn-sm btn-outline-secondary" href="{{ route('erp.wecom.index') }}">
        <i class="fa-solid fa-arrow-left me-1"></i> 返回企业微信设置
    </a>
</div>

@if (session('success'))
    <div class="alert alert-success py-2">{{ session('success') }}</div>
@endif
@if (session('error'))
    <div class="alert alert-warning py-2">{{ session('error') }}</div>
@endif

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>文件列表（共 {{ $total }} 个）</span>
        <span class="small text-muted">
            {{ ($config && $config->status) ? '企业微信已启用' : '企业微信未启用' }}
        </span>
    </div>
    <table class="table table-sm align-middle mb-0">
        <thead class="table-light">
        <tr>
            <th style="width:64px">#</th>
            <th>文件名</th>
            <th>MediaID</th>
            <th style="width:150px">收到时间</th>
            <th style="width:160px" class="text-end">操作</th>
        </tr>
        </thead>
        <tbody>
        @forelse ($files as $f)
            <tr>
                <td class="text-muted">{{ $f->id }}</td>
                <td>{{ $f->file_name ?: '未命名文件' }}</td>
                <td class="small text-muted text-truncate" style="max-width:220px">{{ $f->media_id }}</td>
                <td class="small text-muted">{{ $f->created_at?->format('Y-m-d H:i') }}</td>
                <td class="text-end">
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('erp.wecom.files.download', ['file' => $f->id]) }}">下载</a>
                    <form class="d-inline" method="post" action="{{ route('erp.wecom.files.destroy', ['file' => $f->id]) }}">
                        @csrf @method('delete')
                        <button class="btn btn-sm btn-outline-danger" type="submit">移除</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="5" class="text-center text-muted py-5">
                    收件箱暂无文件。<br>
                    <span class="small">成员在企业微信里给应用发文件后，会由回调写入本表。</span>
                </td>
            </tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="mt-2">{{ $files->links() }}</div>
@endsection
