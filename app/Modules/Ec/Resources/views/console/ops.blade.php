@extends('ec::layouts.app')

@section('title', '操作审计')

@section('content')
<h1 class="mb-4">操作审计</h1>

<div class="card mb-3">
    <div class="card-header">体检项</div>
    <div class="table-responsive">
        <table class="table table-striped mb-0">
            <thead>
                <tr>
                    <th style="width:90px;">类别</th>
                    <th>项目</th>
                    <th>值</th>
                    <th class="text-end" style="width:80px;">结论</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($checks as [$cat, $name, $value, $state])
                    <tr>
                        <td class="small text-muted">{{ $cat }}</td>
                        <td class="small">{{ $name }}</td>
                        <td class="font-monospace small">{{ $value }}</td>
                        <td class="text-end">
                            @if ($state === 'ok')
                                <span class="badge bg-success">正常</span>
                            @elseif ($state === 'warn')
                                <span class="badge bg-warning text-dark">注意</span>
                            @else
                                <span class="badge bg-secondary">提示</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">记录最多的数据表</div>
    <div class="table-responsive">
        <table class="table table-striped mb-0">
            <thead>
                <tr><th>表</th><th class="text-end">行数</th></tr>
            </thead>
            <tbody>
                @foreach ($topTables as $name => $count)
                    <tr>
                        <td class="font-monospace small">{{ $name }}</td>
                        <td class="text-end">{{ number_format($count) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header">日志尾部（最近 10 行）</div>
    <div class="card-body">
        @if (empty($logTail))
            <div class="small text-muted">暂无日志。</div>
        @else
            <pre class="small mb-0" style="max-height:340px;overflow:auto;white-space:pre-wrap;">{{ implode("\n", $logTail) }}</pre>
        @endif
    </div>
</div>
@endsection
