@extends('mes::layouts.app')

@section('title', '后台 · 回收站管理')
@section('sub', 'BOM、工艺路线、SOP、人员持证的软删除记录；可恢复，彻底删除需二次确认')

@section('content')
    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px">
            <div style="font-weight:600">回收站记录</div>
            <div class="text-muted small">共 {{ $stats['total'] }} 条：
                BOM {{ $stats['bom'] }} · 工艺 {{ $stats['routing'] }} · SOP {{ $stats['sop'] }} · 持证 {{ $stats['certification'] }}
            </div>
        </div>

        <div class="alert alert-info small">
            删除主数据时记录会进入回收站，列表默认排除；恢复会连同 BOM 组件行、工艺工序一并恢复。彻底删除不可撤销，系统会先写审计日志。
        </div>

        <table class="mes-table table align-middle">
            <thead>
            <tr>
                <th>类型</th>
                <th>记录</th>
                <th>详情</th>
                <th>删除时间</th>
                <th style="width:260px">操作</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($items as $item)
                <tr>
                    <td><span class="badge bg-secondary">{{ $item['type_label'] }}</span></td>
                    <td><b>{{ $item['title'] }}</b></td>
                    <td class="text-muted small">{{ $item['subtitle'] }}</td>
                    <td>{{ $item['deleted_at'] }}</td>
                    <td>
                        <form method="post" action="{{ route('mes.admin.trash.restore', [$item['type'], $item['id']]) }}" style="display:inline">
                            @csrf
                            <button class="btn btn-sm btn-outline-primary">恢复</button>
                        </form>
                        <form method="post" action="{{ route('mes.admin.trash.force-delete', [$item['type'], $item['id']]) }}" style="display:inline"
                              onsubmit="return confirm('彻底删除后不可恢复，确定继续？')">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger">彻底删除</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">回收站为空。</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
