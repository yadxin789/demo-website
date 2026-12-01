@extends('mes::layouts.app')

@section('title', '后台 · 回收站管理')
@section('sub', '规划中的可恢复删除边界；当前 MES 演示库未启用软删除，本页面只展示规则与候选范围')

@section('content')
    <div class="mes-card">
        <div style="font-weight:600; margin-bottom:12px">回收站候选范围</div>
        <div class="alert alert-info small">
            回收站落地前，业务记录删除应改为软删除（deleted_at），列表默认排除已删除记录；恢复、彻底删除和删除原因必须记录操作人、时间与原始单据号。
        </div>

        <ul class="text-muted">
            @foreach ($modules as $module)
                <li>{{ $module }}</li>
            @endforeach
        </ul>
    </div>

    <div class="mes-card mt-3">
        <div style="font-weight:600; margin-bottom:8px">本批次边界</div>
        <div class="text-muted small">
            当前页面不提供「彻底删除」和「恢复」按钮。备份、审计日志、软删除字段和删除审批流程属于后续 Sprint，避免在没有留痕和回滚边界时误删演示追溯数据。
        </div>
    </div>
@endsection
