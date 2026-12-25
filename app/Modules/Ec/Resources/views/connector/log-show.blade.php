@extends('ec::layouts.app')
@section('title', '调用日志详情')
@section('content')
<div class="ec-page-head">
    <h1 class="mb-0">调用日志 #{{ $log->id }}</h1>
    <a href="{{ route('ec.connector.logs') }}" class="btn btn-outline-secondary btn-sm">返回</a>
</div>
<div class="row g-3">
    <div class="col-lg-5">
        <div class="card ec-card">
            <div class="card-header">基础信息</div>
            <div class="card-body">
                @foreach ([
                    ['label' => '适配器 / 方法', 'value' => $log->adapter . '::' . $log->method],
                    ['label' => '方向', 'value' => $log->direction],
                    ['label' => '接口', 'value' => $log->endpoint ?: '—'],
                    ['label' => '状态', 'value' => $log->status . ($log->http_code ? '（HTTP ' . $log->http_code . '）' : '')],
                    ['label' => '耗时', 'value' => $log->duration_ms . ' ms'],
                    ['label' => '操作人', 'value' => $log->operator_id ?: '系统'],
                    ['label' => '错误信息', 'value' => $log->error_message ?: '—'],
                ] as $panel)
                    <div class="ec-detail-row">
                        <div class="ec-detail-label">{{ $panel['label'] }}</div>
                        <div class="ec-detail-value">{{ $panel['value'] }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card ec-card mb-3">
            <div class="card-header">请求摘要</div>
            <div class="card-body"><pre class="mb-0 small">{{ $log->request_summary ?: '—' }}</pre></div>
        </div>
        <div class="card ec-card">
            <div class="card-header">响应摘要</div>
            <div class="card-body"><pre class="mb-0 small">{{ $log->response_summary ?: '—' }}</pre></div>
        </div>
    </div>
</div>
@endsection
