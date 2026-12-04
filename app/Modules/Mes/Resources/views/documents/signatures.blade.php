@extends('mes::layouts.app')

@section('title', '签名台账')
@section('sub', '电子签名流水 · 只增不删')

@push('styles')
    <style>
        .ds-tabs { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 12px; }
        .ds-tab { padding: 5px 12px; border-radius: 999px; font-size: 12px; color: #52637a; background: #f2f5fa; text-decoration: none; }
        .ds-tab.on { background: #16233f; color: #fff; }
        .ds-tbl-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
        .ds-tbl-wrap .mes-table { min-width: 1020px; }
        .ds-code { font-family: ui-monospace, Consolas, monospace; font-size: 12px; color: #1c5fa8; white-space: nowrap; }
        .ds-mini { font-size: 11px; color: #8a97a8; }
        .ds-badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; line-height: 1.7; white-space: nowrap; }
        .ds-badge.submit { background: #eceff4; color: #5b6a7f; }
        .ds-badge.approve { background: #e6f6ea; color: #237032; }
        .ds-badge.reject { background: #ffe9ef; color: #b0254d; }
        .ds-badge.obsolete { background: #f0f1f4; color: #8a97a8; }
        .ds-badge.acknowledge { background: #e7f1ff; color: #1c5fa8; }
        .ds-hash { font-family: ui-monospace, Consolas, monospace; font-size: 11px; color: #6b7a90; }
        .ds-scroll-hint { display: none; }
        @media (max-width: 640px) {
            .ds-tbl-wrap .mes-table { min-width: 720px; }
            .ds-scroll-hint { display: block; color: #a85700; }
            .ds-hide-sm { display: none; }
        }
    </style>
@endpush

@section('content')
    @php
        $actions = ['' => '全部'] + \App\Modules\Mes\Models\DocumentSignature::ACTIONS;
    @endphp

    <div class="mes-card">
        <div class="ds-tabs">
            @foreach ($actions as $value => $label)
                <a class="ds-tab {{ $action === $value ? 'on' : '' }}"
                   href="{{ route('mes.documents.signatures', array_filter(['action' => $value])) }}">{{ $label }}</a>
            @endforeach
        </div>
        <div class="ds-scroll-hint ds-mini">窄屏可左右滑动表格查看全部列</div>
        <div class="ds-tbl-wrap">
            <table class="mes-table">
                <thead>
                <tr>
                    <th>签名时间</th>
                    <th>文档</th>
                    <th>版本</th>
                    <th>动作</th>
                    <th>签名人</th>
                    <th class="ds-hide-sm">角色</th>
                    <th>含义声明</th>
                    <th class="ds-hide-sm">IP</th>
                    <th class="ds-hide-sm">内容指纹</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td class="ds-mini" style="white-space:nowrap">{{ $row['signed_at'] }}</td>
                        <td>
                            <span class="ds-code">{{ $row['document_code'] }}</span>
                            <div class="ds-mini">{{ $row['document_title'] }}</div>
                        </td>
                        <td>{{ $row['version_no'] }}</td>
                        <td><span class="ds-badge {{ $row['action'] }}">{{ $row['action_label'] }}</span></td>
                        <td>{{ $row['signer_name'] }}</td>
                        <td class="ds-hide-sm ds-mini">{{ $row['signer_role'] ?? '—' }}</td>
                        <td class="ds-mini">{{ $row['meaning'] }}</td>
                        <td class="ds-hide-sm ds-mini">{{ $row['ip'] ?? '—' }}</td>
                        <td class="ds-hide-sm"><span class="ds-hash">{{ $row['content_hash'] ? substr($row['content_hash'], 0, 12).'…' : '—' }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="ds-mini" style="text-align:center;padding:24px">没有签名记录</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="ds-mini" style="margin-top:10px">
            台账只展示最近 100 条；签名记录不提供编辑与删除，失败尝试（密码错误）写入审计日志而非签名台账。
        </div>
    </div>
@endsection
