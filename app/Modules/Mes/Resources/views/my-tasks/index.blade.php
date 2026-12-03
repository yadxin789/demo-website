@extends('mes::layouts.app')

@section('title', '移动报工台')
@section('sub', $isAdmin ? '管理员视角：全车间在制工序 · 手机/平板可直接报工' : '派给我的工序 · 断网自动暂存，联网自动补传')
@section('body_class', 'mes-mobile-hub-page')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/mes/mobile-report.css') }}">
@endpush

@section('content')
    <div class="mes-mobile-hero">
        <div class="hero-icon"><i class="fa-solid fa-tablet-screen-button"></i></div>
        <div class="hero-main">
            <b>移动报工台</b>
            <span>车间手机 / 平板浏览器直接报工；断网先存本机，恢复网络后按顺序补传，不重复入账。</span>
        </div>
        <div class="hero-actions">
            <span class="mes-connectivity" data-mes-connectivity>在线</span>
            <button type="button" class="mes-queue-button" data-mes-queue-button>
                <i class="fa-solid fa-cloud-arrow-up"></i> 离线队列 <b data-mes-queue-count>0</b>
            </button>
        </div>
    </div>
    <div class="mes-mobile-banner" data-mes-offline-banner hidden></div>
    <div class="mes-card" data-mes-sync-note hidden style="margin-bottom:14px; padding:10px 13px; color:#1c6b33; background:#effbf3; border:1px solid #c9efd6"></div>

    <div class="mes-kpis">
        <div class="mes-kpi">
            <div class="lbl">待开工</div>
            <div class="num">{{ $stat['waiting'] }}</div>
            <div class="hint">已派工还没动</div>
        </div>
        <div class="mes-kpi orange">
            <div class="lbl">进行中</div>
            <div class="num">{{ $stat['running'] }}</div>
            <div class="hint">正在做的工序</div>
        </div>
        <div class="mes-kpi ok">
            <div class="lbl">我今日报工</div>
            <div class="num">{{ $stat['today_count'] }}</div>
            <div class="hint">笔数</div>
        </div>
        <div class="mes-kpi ok">
            <div class="lbl">我今日合格</div>
            <div class="num">{{ rtrim(rtrim(number_format($stat['today_ok'], 3), '0'), '.') }}</div>
            <div class="hint">件</div>
        </div>
    </div>

    <div class="mes-card" style="margin-bottom:14px">
        <form method="get" action="{{ route('mes.my-tasks.index') }}" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap">
            <span style="font-size:13px; font-weight:600; color:#16233f"><i class="fa-solid fa-qrcode"></i> 扫码带出</span>
            <input type="text" name="scan" value="{{ $scanCode }}" class="form-control form-control-sm"
                   style="width:280px; font-family:ui-monospace,Consolas,monospace" placeholder="扫工单号 / 批次号" autocomplete="off">
            @if ($onlyMine)
                <input type="hidden" name="mine" value="1">
            @endif
            <button class="btn btn-sm btn-primary">扫码查找</button>
            @if ($scanCode !== '')
                <a class="btn btn-sm btn-light" href="{{ route('mes.my-tasks.index') }}">清空</a>
            @endif
            <span class="mini" style="margin-left:auto">
                @if ($scanCode !== '')
                    当前只显示扫码命中的那张工单
                @else
                    扫码枪扫完自动回车即可，跳到 <a href="{{ route('mes.scan.index') }}">扫码采集</a> 可用摄像头
                @endif
            </span>
        </form>
        @if ($scanHit && ! $scanHit['ok'])
            <div class="alert alert-warning py-2 mt-2 mb-0" style="font-size:13px">{{ $scanHit['message'] }}</div>
        @elseif ($scanHit && $scanHit['ok'])
            <div class="alert alert-success py-2 mt-2 mb-0" style="font-size:13px">
                已命中 {{ $scanHit['label'] }}：{{ $scanHit['sub'] }}
            </div>
        @endif
    </div>

    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:14px">
            <div style="font-size:13px; color:#4a5568">
                @if ($isAdmin && ! $onlyMine)
                    <b>{{ $me->name }}</b> 是管理员，下面列的是<b>全车间</b>待做工序；
                @else
                    <b>{{ $me->name }}</b> 名下待做工序；
                @endif
                报工后工序完成数自动累加，做满计划量这道工序就转「已完成」。
            </div>
            @if ($isAdmin)
                <div style="display:flex; gap:8px">
                    <a class="btn btn-sm {{ $onlyMine ? 'btn-outline-secondary' : 'btn-primary' }}" href="{{ route('mes.my-tasks.index') }}">全车间</a>
                    <a class="btn btn-sm {{ $onlyMine ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('mes.my-tasks.index', ['mine' => 1]) }}">只看我的</a>
                </div>
            @endif
        </div>

        <div class="mes-task-list">
        @forelse ($ops as $op)
            @php
                $done = (float) $op->done_qty;
                $plan = (float) $op->plan_qty;
                $rate = $plan > 0 ? min(100, (int) round($done / $plan * 100)) : 0;
                $remain = max(0, $plan - $done);
            @endphp
            <div class="mes-task-card">
                <div class="task-top">
                    <div>
                        <div class="task-order">
                            {{ $op->workOrder?->order_no }} · 优先级 P{{ $op->workOrder?->priority }}
                        </div>
                        <div class="task-name">
                           {{ $op->op_no }} {{ $op->op_name }}
                        </div>
                        <div class="task-meta">
                            {{ $op->workOrder?->product?->name }} · {{ $op->workCenter?->name ?? '未指定工作中心' }}
                        </div>
                    </div>
                    <div style="text-align:right">
                        <span class="mes-badge {{ $op->status === 'in_progress' ? 'b-progress' : 'b-released' }}">
                            {{ $op->status === 'in_progress' ? '进行中' : '待开工' }}
                        </span>
                    </div>
                </div>

                <div class="task-progress">
                    <div class="task-bar"><i style="width:{{ $rate }}%; background:{{ $rate >= 100 ? '#2f9e44' : '#f08c00' }}"></i></div>
                    <div class="task-qty">
                        已做 {{ rtrim(rtrim(number_format($done, 3), '0'), '.') }} / {{ rtrim(rtrim(number_format($plan, 3), '0'), '.') }}
                        · 还剩 <b>{{ rtrim(rtrim(number_format($remain, 3), '0'), '.') }}</b>
                    </div>
                </div>

                <div class="task-actions">
                    <a class="btn btn-primary" href="{{ route('mes.my-tasks.report', $op) }}">
                        <i class="fa-solid fa-pen-to-square"></i> 去报工
                    </a>
                </div>
            </div>
        @empty
            <div class="mes-empty">
                @if ($isAdmin && ! $onlyMine)
                    全车间没有待做工序 —— 工单都完成了，或者还没下达。
                @else
                    你名下暂时没有派到工序。可以让班组长在工单详情页「一键派工」，或切到「全车间」看别人的活。
                @endif
            </div>
        @endforelse
        </div>

        <div style="margin-top:6px">{{ $ops->links() }}</div>
    </div>
@endsection

@push('scripts')
<script>
window.MES_MOBILE_REPORT = {
    page: 'index',
    csrf: @json(csrf_token()),
    redirectUrl: @json(route('mes.my-tasks.index'))
};
</script>
<script src="{{ asset('assets/mes/mobile-report.js') }}"></script>
@endpush
