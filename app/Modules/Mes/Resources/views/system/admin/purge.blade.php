@extends('mes::layouts.app')

@section('title', '后台 · 垃圾数据与历史清理')
@section('sub', '编译视图、缓存与历史流水清理；业务历史按保留天数清理并写审计')

@section('content')
    <div class="mes-card">
        <div style="font-weight:600; margin-bottom:12px">运行垃圾</div>
        <div class="row g-3">
            <div class="col-md-4"><div class="border rounded p-3"><div class="text-muted small">编译视图</div><div class="fs-5">{{ $compiledViews }}</div></div></div>
            <div class="col-md-4"><div class="border rounded p-3"><div class="text-muted small">数据库会话</div><div class="fs-5">{{ $sessions }}</div></div></div>
            <div class="col-md-4"><div class="border rounded p-3"><div class="text-muted small">缓存驱动</div><div class="fs-5">{{ $cacheDriver }}</div></div></div>
        </div>
        <form method="post" action="{{ route('mes.admin.purge.clear-cache') }}" class="mt-3"
              onsubmit="return confirm('确认清理应用缓存与编译视图？业务数据不会被删除。')">
            @csrf
            <button class="btn btn-sm btn-outline-secondary">清理应用缓存与编译视图</button>
            <span class="text-muted small ms-2">不删除任何业务数据。</span>
        </form>
    </div>

    <div class="mes-card mt-3">
        <div style="font-weight:600; margin-bottom:8px">业务历史清理</div>
        <div class="alert alert-warning small">
            清理按「保留最近 N 天」执行，删除前必须输入确认词 DELETE；每次清理都会写入后台审计日志。审计日志自身至少保留 90 天。
        </div>

        <table class="mes-table table align-middle">
            <thead>
            <tr>
                <th>清理对象</th>
                <th>说明</th>
                <th>当前行数</th>
                <th>默认保留后可清理</th>
                <th style="width:340px">执行</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($targets as $key => $target)
                <tr>
                    <td><b>{{ $target['label'] }}</b><div class="text-muted small">{{ $key }}</div></td>
                    <td class="small">{{ $target['note'] }}</td>
                    <td>{{ number_format($target['total']) }}</td>
                    <td>{{ number_format($target['eligible']) }} <span class="text-muted small">（{{ $target['default_days'] }} 天）</span></td>
                    <td>
                        <form method="post" action="{{ route('mes.admin.purge.history') }}" class="d-flex gap-2"
                              onsubmit="return confirm('确认清理该对象的历史数据？')">
                            @csrf
                            <input type="hidden" name="target" value="{{ $key }}">
                            <input name="days" type="number" min="{{ $target['min_days'] }}" max="3650"
                                   value="{{ $target['default_days'] }}" class="form-control form-control-sm" style="width:90px" title="保留天数">
                            <input name="confirm" class="form-control form-control-sm" style="width:100px" placeholder="DELETE" required>
                            <button class="btn btn-sm btn-outline-danger">清理</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
