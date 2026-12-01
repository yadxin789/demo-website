@extends('mes::layouts.app')

@section('title', '后台 · 定时任务与队列监控')
@section('sub', '查看 MES 演示库运行时、数据库、缓存、会话与队列健康状态')

@section('content')
    <div class="mes-kpis">
        <div class="mes-kpi {{ $storageWritable ? 'ok' : 'bad' }}">
            <div class="lbl">存储目录</div>
            <div class="num">{{ $storageWritable ? '可写' : '不可写' }}</div>
            <div class="hint">storage/app</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">数据表</div>
            <div class="num">{{ $tables }}</div>
            <div class="hint">MES SQLite</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">数据库大小</div>
            <div class="num">{{ $dbSize >= 1048576 ? number_format($dbSize / 1048576, 1) : number_format($dbSize / 1024, 1) }}</div>
            <div class="hint">{{ $dbSize >= 1048576 ? 'MB' : 'KB' }}</div>
        </div>
        <div class="mes-kpi {{ $failedJobs === 0 ? 'ok' : 'bad' }}">
            <div class="lbl">失败任务</div>
            <div class="num">{{ $failedJobs }}</div>
            <div class="hint">failed_jobs</div>
        </div>
    </div>

    <div class="mes-card mt-3">
        <div style="font-weight:600; margin-bottom:12px">运行时信息</div>
        <table class="mes-table table mb-0">
            <tbody>
            <tr><th style="width:180px">PHP 版本</th><td>{{ $phpVersion }}</td></tr>
            <tr><th>Laravel 版本</th><td>{{ $laravelVersion }}</td></tr>
            <tr><th>缓存驱动</th><td>{{ $cacheDriver }}</td></tr>
            <tr><th>会话驱动</th><td>{{ $sessionDriver }}</td></tr>
            <tr><th>队列连接</th><td>{{ $queueConnection }}</td></tr>
            <tr><th>队列待处理任务</th><td>{{ $queueJobs }} 条 @if ($queueConnection === 'sync')（sync 演示模式不落队列）@endif</td></tr>
            <tr><th>定时任务</th><td>{{ count($scheduledTasks) === 0 ? '当前未注册额外 MES 计划任务' : implode('、', $scheduledTasks) }}</td></tr>
            <tr><th>审计日志</th><td>已记录后台配置保存、备份创建/下载和缓存清理动作；完整业务操作留痕列入后续批次</td></tr>
            </tbody>
        </table>
    </div>
@endsection
