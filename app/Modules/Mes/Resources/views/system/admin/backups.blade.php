@extends('mes::layouts.app')

@section('title', '后台 · 数据库备份与恢复')
@section('sub', 'MES SQLite 备份创建、下载与还原；还原会覆盖当前数据库，需输入完整文件名二次确认')

@section('content')
    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px">
            <div style="font-weight:600">备份文件</div>
            <form method="post" action="{{ route('mes.admin.backup.store') }}">
                @csrf
                <button class="btn btn-sm btn-primary">创建备份</button>
            </form>
        </div>

        <div class="alert alert-warning small">
            还原前系统会自动把当前数据库另存为一份安全备份，并校验目标文件的 SQLite 头、完整性与核心表；还原后自动补跑 MES 迁移。还原会回退到备份时点的业务数据，请确认后再操作。
        </div>

        <table class="mes-table table mb-0">
            <thead>
            <tr>
                <th>备份文件</th>
                <th>大小</th>
                <th>创建时间</th>
                <th>操作</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($backups as $backup)
                @php
                    $sizeText = $backup['size'] >= 1048576
                        ? number_format($backup['size'] / 1048576, 1).' MB'
                        : number_format($backup['size'] / 1024, 1).' KB';
                @endphp
                <tr>
                    <td>{{ $backup['name'] }}</td>
                    <td>{{ $sizeText }}</td>
                    <td>{{ $backup['created_at'] }}</td>
                    <td>
                        <a href="{{ route('mes.admin.backup.download', $backup['name']) }}">下载</a>
                        <form method="post" action="{{ route('mes.admin.backup.restore', $backup['name']) }}"
                              style="display:inline-flex; gap:6px; margin-left:10px"
                              onsubmit="return confirm('还原会用该备份覆盖当前 MES 数据库，确定继续？')">
                            @csrf
                            <input name="restore_confirm" class="form-control form-control-sm" style="width:220px"
                                   placeholder="输入完整文件名确认" required>
                            <button class="btn btn-sm btn-outline-danger">还原</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-muted">暂无备份文件，可点击「创建备份」生成当前数据库副本。</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
