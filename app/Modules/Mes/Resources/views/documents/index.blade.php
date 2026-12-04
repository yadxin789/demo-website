@extends('mes::layouts.app')

@section('title', '文档受控')
@section('sub', 'SOP 版本受控 · 电子签名 · 审批留痕')

@push('styles')
    <style>
        .dc-kpi-num { font-size: 23px; font-weight: 700; line-height: 1.45; font-variant-numeric: tabular-nums; }
        .dc-kpi-num small { font-size: 12px; font-weight: 500; color: #8a97a8; margin-left: 2px; }
        .dc-filters { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-bottom: 14px; }
        .dc-tabs { display: flex; gap: 6px; flex-wrap: wrap; }
        .dc-tab { padding: 5px 12px; border-radius: 999px; font-size: 12px; color: #52637a; background: #f2f5fa; text-decoration: none; }
        .dc-tab.on { background: #16233f; color: #fff; }
        .dc-tbl-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
        .dc-tbl-wrap .mes-table { min-width: 1080px; }
        .dc-code { font-family: ui-monospace, Consolas, monospace; font-size: 12px; color: #1c5fa8; white-space: nowrap; }
        .dc-title { font-size: 13px; color: #16233f; }
        .dc-mini { font-size: 11px; color: #8a97a8; }
        .dc-badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; line-height: 1.7; white-space: nowrap; }
        .dc-badge.effective { background: #e6f6ea; color: #237032; }
        .dc-badge.pending { background: #fff4e0; color: #a85700; }
        .dc-badge.draft { background: #eceff4; color: #5b6a7f; }
        .dc-badge.rejected { background: #ffe9ef; color: #b0254d; }
        .dc-badge.obsolete { background: #f0f1f4; color: #8a97a8; }
        .dc-badge.uncontrolled { background: #fde8e8; color: #b02a2a; border: 1px dashed #e8a3a3; }
        .dc-sign { font-size: 11px; color: #237032; }
        .dc-sign.none { color: #b0254d; }
        .dc-note { font-size: 12px; color: #7b8899; line-height: 1.9; }
        .dc-legend { display: flex; gap: 14px; flex-wrap: wrap; font-size: 12px; color: #52637a; }
        .dc-scroll-hint { display: none; }

        @media (max-width: 640px) {
            .mes-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
            .mes-kpi { padding: 10px 12px; }
            .dc-kpi-num { font-size: 19px; }
            .dc-tbl-wrap .mes-table { min-width: 760px; }
            .dc-scroll-hint { display: inline; color: #a85700; }
            .dc-hide-sm { display: none; }
        }
    </style>
@endpush

@section('content')
    @php
        $badges = [
            'effective' => '生效', 'pending' => '待审批', 'draft' => '草稿中',
            'rejected' => '已驳回', 'obsolete' => '已作废', 'uncontrolled' => '未受控',
        ];
        $tabs = ['' => '全部'] + $badges;
    @endphp

    <div class="mes-kpis">
        <div class="mes-kpi">
            <div class="lbl">受控文档</div>
            <div class="dc-kpi-num">{{ $summary['total'] }}<small>份</small></div>
            <div class="hint">SOP 总数 · 覆盖 {{ $summary['coverage'] }}% 工序指导书</div>
        </div>
        <div class="mes-kpi ok">
            <div class="lbl">生效版本</div>
            <div class="dc-kpi-num">{{ $summary['effective'] }}<small>份</small></div>
            <div class="hint">已批准且有电子签名 · 作废 {{ $summary['obsolete'] }} 份</div>
        </div>
        <div class="mes-kpi {{ $summary['pending'] > 0 ? 'orange' : '' }}">
            <div class="lbl">待审批</div>
            <div class="dc-kpi-num">{{ $summary['pending'] }}<small>份</small></div>
            <div class="hint">草稿 {{ $summary['draft'] }} · 驳回待改 {{ $summary['rejected'] }} · 未受控 {{ $summary['uncontrolled'] }}</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">电子签名</div>
            <div class="dc-kpi-num">{{ $summary['signatures'] }}<small>条</small></div>
            <div class="hint">已签名版本 {{ $summary['signed_versions'] }} · 阅读确认 {{ $summary['acknowledgements'] }} 条</div>
        </div>
    </div>

    <div class="mes-card">
        <div class="dc-filters">
            <div class="dc-tabs">
                @foreach ($tabs as $value => $label)
                    <a class="dc-tab {{ $status === $value ? 'on' : '' }}"
                       href="{{ route('mes.documents.index', array_filter(['status' => $value, 'q' => $keyword])) }}">{{ $label }}</a>
                @endforeach
            </div>
            <div class="spacer" style="margin-left:auto">
                <form method="get" action="{{ route('mes.documents.index') }}" style="display:flex;gap:6px">
                    @if ($status !== '')<input type="hidden" name="status" value="{{ $status }}">@endif
                    <input name="q" value="{{ $keyword }}" class="form-control form-control-sm" placeholder="编号 / 标题" style="width:180px">
                    <button class="btn btn-sm btn-light">搜索</button>
                </form>
            </div>
            <a class="btn btn-sm btn-light" href="{{ route('mes.documents.signatures') }}">
                <i class="fa-solid fa-signature"></i> 签名台账
            </a>
        </div>

        <div class="dc-scroll-hint dc-mini">窄屏可左右滑动表格查看全部列</div>

        <div class="dc-tbl-wrap">
            <table class="mes-table">
                <thead>
                <tr>
                    <th>文档</th>
                    <th>工序 / 产品</th>
                    <th>当前生效版本</th>
                    <th>待处理版本</th>
                    <th class="dc-hide-sm">版本数</th>
                    <th class="dc-hide-sm">签名</th>
                    <th class="dc-hide-sm">批准人</th>
                    <th>控制状态</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td>
                            <span class="dc-code">{{ $row['code'] }}</span>
                            <div class="dc-title">{{ $row['title'] }}</div>
                        </td>
                        <td class="dc-mini">
                            {{ $row['operation'] ?? '—' }}
                            @if ($row['product'])<div>{{ $row['product'] }}</div>@endif
                        </td>
                        <td>
                            @if ($row['current'])
                                <div style="font-weight:600">{{ $row['current']['version_no'] }}</div>
                                <div class="dc-mini">{{ $row['current']['effective_on'] ?? '未设生效日' }}</div>
                            @else
                                <span class="dc-mini">—</span>
                            @endif
                        </td>
                        <td>
                            @if ($row['open'])
                                <span class="dc-badge {{ $row['open']['status'] }}">{{ $row['open']['status_label'] }}</span>
                                <div class="dc-mini">{{ $row['open']['version_no'] }} · {{ $row['open']['created_by'] ?? '—' }}</div>
                            @else
                                <span class="dc-mini">—</span>
                            @endif
                        </td>
                        <td class="dc-hide-sm">{{ $row['version_count'] }}</td>
                        <td class="dc-hide-sm">
                            @if ($row['current'] && $row['current']['signed'])
                                <span class="dc-sign"><i class="fa-solid fa-check"></i> 已签名</span>
                            @else
                                <span class="dc-sign none"><i class="fa-solid fa-minus"></i> 无签名</span>
                            @endif
                        </td>
                        <td class="dc-hide-sm dc-mini">{{ $row['current']['decided_by'] ?? '—' }}</td>
                        <td><span class="dc-badge {{ $row['control_status'] }}">{{ $badges[$row['control_status']] ?? $row['control_status'] }}</span></td>
                        <td><a class="btn btn-sm btn-light" href="{{ route('mes.documents.show', $row['id']) }}">查看</a></td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="dc-mini" style="text-align:center;padding:24px">没有匹配的文档</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mes-card">
        <div style="font-weight:600;font-size:14px;margin-bottom:8px">受控规则</div>
        <div class="dc-note">
            1. 受控文档不允许原地改内容：改版必须「新建版本 → 提交审批 → 批准生效」，旧生效版本自动转作废并留系统签名。<br>
            2. 批准 / 驳回 / 作废必须重新输入登录密码，签名记录含签名人、角色、含义声明、时间、IP 与内容指纹。<br>
            3. 批准人不能是提交人（职责分离）；批准即同步 SOP 主表，现场查询与下载始终拿当前生效版本。<br>
            4. 附件指纹 = 文件 sha256；签名后文件被替换会在详情页提示「指纹不一致」。
        </div>
    </div>
@endsection
