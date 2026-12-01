@extends('mes::layouts.app')

@section('title', '后台 · 数据库备份与恢复')
@section('sub', 'MES SQLite 备份列表、创建与下载；还原操作涉及数据覆盖，本批次暂不开放')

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
            备份文件为当前 mes.sqlite 的副本。还原会覆盖现有生产演示数据，需要二次确认、操作留痕和回滚备份；本批次只提供列表、创建和下载。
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
                        <span class="text-muted ms-2">还原暂未开放</span>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-muted">暂无备份文件，可点击「创建备份」生成当前数据库副本。</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
