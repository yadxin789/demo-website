@extends('mes::layouts.app')

@section('title', $insight->typeLabel() . ' · ' . $insight->insight_no)
@section('sub', '分析快照 · 可复核 · 不自动执行')

@push('styles')
<style>
    .ai-head { background:#fff; border:1px solid #e9eef5; border-radius:14px; padding:18px; }
    .ai-badge { font-size:11px; padding:3px 8px; border-radius:999px; font-weight:600; white-space:nowrap; }
    .ai-critical { background:#fde8e8; color:#b42318; }
    .ai-high { background:#fff0e0; color:#b54708; }
    .ai-medium { background:#fff7d6; color:#8a6100; }
    .ai-low { background:#e9f7ef; color:#117a45; }
    .ai-info { background:#eef4ff; color:#2557a7; }
    .ai-kpis { display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:12px; }
    .ai-kpi { background:#fff; border:1px solid #e9eef5; border-radius:12px; padding:13px 15px; min-width:0; }
    .ai-kpi .n { font-size:24px; font-weight:700; color:#16233f; }
    .ai-kpi .l { font-size:12px; color:#7c8aa0; }
    .ai-split { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
    .ai-split > * { min-width:0; }
    .ai-evidence { margin:0; padding-left:17px; font-size:12px; color:#5d6b80; }
    .ai-evidence li { margin:2px 0; }
    .ai-answer { white-space:pre-wrap; line-height:1.85; font-size:14px; }
    .ai-source { border:1px solid #e9eef5; border-radius:10px; padding:10px 12px; background:#fbfcfe; }
    .ai-source + .ai-source { margin-top:8px; }
    .ai-img { width:100%; height:auto; border-radius:10px; border:1px solid #e3e9f2; background:#f6f8fb; }
    .ai-metrics { display:grid; grid-template-columns:repeat(3, minmax(0,1fr)); gap:8px; }
    .ai-metric { background:#f8fafc; border:1px solid #e9eef5; border-radius:9px; padding:9px 10px; }
    .ai-metric .v { font-weight:700; font-size:16px; }
    .ai-metric .k { font-size:11px; color:#7c8aa0; }
    .ai-note { font-size:12px; color:#7c8aa0; line-height:1.7; }
    @media (max-width: 900px) {
        .ai-kpis { grid-template-columns:repeat(2, minmax(0,1fr)); }
        .ai-split { grid-template-columns:1fr; }
        .ai-metrics { grid-template-columns:repeat(2, minmax(0,1fr)); }
    }
</style>
@endpush

@section('content')
    @php
        $payload = $insight->payload ?? [];
        $riskLabels = \App\Modules\Mes\Models\AiInsight::RISKS;
    @endphp

    <div class="ai-head mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="badge text-bg-light border">{{ $insight->typeLabel() }}</span>
                    <span class="ai-badge ai-{{ $insight->risk_level }}">{{ $riskLabels[$insight->risk_level] ?? $insight->risk_level }}</span>
                    @if ($insight->isAcked())<span class="badge text-bg-success">已阅</span>@else<span class="badge text-bg-warning">待处理</span>@endif
                </div>
                <h1 class="h5 mt-2 mb-1">{{ $insight->title }}</h1>
                <div class="text-muted small">
                    {{ $insight->insight_no }} · 生成 {{ $insight->generated_at?->format('Y-m-d H:i') }} · {{ $insight->generated_by }}
                    · 引擎 {{ $insight->model ?: 'local' }}
                    @if ($insight->score !== null) · 风险分 {{ $insight->score }} @endif
                </div>
            </div>
            <div class="d-flex gap-2">
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.ai.assist.index') }}">返回列表</a>
                @if ($insight->type === 'schedule' && auth('mes')->user()?->can('ai.schedule'))
                    <form method="post" action="{{ route('mes.ai.assist.schedule') }}">@csrf<button class="btn btn-sm btn-primary" type="submit">重新生成</button></form>
                @elseif ($insight->type === 'anomaly' && auth('mes')->user()?->can('ai.anomaly'))
                    <form method="post" action="{{ route('mes.ai.assist.anomaly') }}">@csrf<button class="btn btn-sm btn-primary" type="submit">重新扫描</button></form>
                @endif
            </div>
        </div>
        <div class="alert alert-light border small mt-3 mb-0">{{ $insight->summary }}</div>
    </div>

    @if ($insight->type === 'schedule')
        @php($sum = $payload['summary'] ?? [])
        <div class="ai-kpis mb-3">
            <div class="ai-kpi"><div class="n">{{ $sum['orders'] ?? 0 }}</div><div class="l">待排工单</div></div>
            <div class="ai-kpi"><div class="n" style="color:#b42318">{{ $sum['high'] ?? 0 }}</div><div class="l">高优先</div></div>
            <div class="ai-kpi"><div class="n" style="color:#b54708">{{ $sum['overdue'] ?? 0 }}</div><div class="l">已超期</div></div>
            <div class="ai-kpi"><div class="n">{{ $sum['shortage'] ?? 0 }}</div><div class="l">缺料工单</div></div>
        </div>

        @if (!empty($payload['capacity_alerts']))
            <div class="alert alert-warning small">
                <b>产能超载：</b>
                @foreach ($payload['capacity_alerts'] as $c)
                    {{ $c['center'] }} 待做 {{ number_format($c['minutes']) }} 分钟 / 日产能 {{ $c['daily_capacity'] }} 分钟（{{ $c['load_pct'] }}%）@if (!$loop->last)；@else。@endif
                @endforeach
                建议与计划员确认加班、外协或顺延。
            </div>
        @endif

        <div class="mes-card mb-3">
            <div class="fw-semibold mb-2">建议顺序</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>#</th><th>工单</th><th>产品</th><th>交期 / 进度</th><th>分数</th><th>判断依据</th><th>建议动作</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($payload['items'] ?? [] as $item)
                        <tr>
                            <td class="fw-semibold">{{ $item['rank'] }}</td>
                            <td class="text-nowrap"><a href="{{ $item['url'] }}">{{ $item['order_no'] }}</a><div class="text-muted small">{{ $item['status_label'] }}</div></td>
                            <td style="min-width:150px">{{ $item['product'] }}</td>
                            <td style="min-width:130px">
                                <div class="small">交期 {{ $item['due'] ?? '—' }}</div>
                                <div class="small text-muted">完成 {{ $item['progress'] }}%（{{ $item['done_qty'] }}/{{ $item['plan_qty'] }}）</div>
                                <div class="progress mt-1" style="height:4px"><div class="progress-bar" style="width:{{ min(100, $item['progress']) }}%"></div></div>
                            </td>
                            <td><span class="ai-badge ai-{{ $item['risk_level'] }}">{{ $item['score'] }}</span></td>
                            <td style="min-width:230px">
                                <ul class="ai-evidence">
                                    @foreach ($item['reasons'] as $reason)<li>{{ $reason }}</li>@endforeach
                                </ul>
                            </td>
                            <td class="small" style="min-width:150px">{{ $item['action'] }}</td>
                            <td><a class="btn btn-sm btn-outline-secondary" href="{{ $item['url'] }}">工单</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-3">没有待排工单。</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="ai-split">
            <div class="mes-card">
                <div class="fw-semibold mb-2">工作中心负载</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>工作中心</th><th>待做分钟</th><th>日产能</th><th>负载</th></tr></thead>
                        <tbody>
                        @forelse ($payload['capacity'] ?? [] as $c)
                            <tr><td>{{ $c['center'] }}</td><td>{{ number_format($c['minutes']) }}</td><td>{{ $c['daily_capacity'] }}</td>
                                <td class="{{ $c['load_pct'] > 100 ? 'text-danger fw-semibold' : '' }}">{{ $c['load_pct'] }}%</td></tr>
                        @empty
                            <tr><td colspan="4" class="text-muted text-center">无负载数据</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="mes-card">
                <div class="fw-semibold mb-2">口径与边界</div>
                <div class="ai-note">{{ $payload['method'] ?? '' }}</div>
                <hr>
                <div class="ai-note">{{ $payload['boundary'] ?? '' }}</div>
                <div class="ai-note mt-2">数据时点：{{ $payload['generated_at'] ?? '—' }}</div>
            </div>
        </div>
    @elseif ($insight->type === 'anomaly')
        @php($sum = $payload['summary'] ?? [])
        <div class="ai-kpis mb-3">
            <div class="ai-kpi"><div class="n">{{ $sum['items'] ?? 0 }}</div><div class="l">风险项</div></div>
            <div class="ai-kpi"><div class="n" style="color:#b42318">{{ $sum['critical'] ?? 0 }}</div><div class="l">紧急</div></div>
            <div class="ai-kpi"><div class="n" style="color:#b54708">{{ $sum['high'] ?? 0 }}</div><div class="l">高风险</div></div>
            <div class="ai-kpi"><div class="n">{{ $sum['scanned'] ?? 0 }}</div><div class="l">扫描对象</div></div>
        </div>

        <div class="d-flex flex-wrap gap-2 mb-3">
            @foreach (['equipment' => '设备', 'quality' => '质量', 'shopfloor' => '现场', 'delivery' => '交付'] as $key => $label)
                <span class="badge text-bg-light border">{{ $label }} {{ $sum[$key] ?? 0 }}</span>
            @endforeach
        </div>

        <div class="ai-split">
            @forelse ($payload['items'] ?? [] as $item)
                <div class="mes-card">
                    <div class="d-flex justify-content-between gap-2">
                        <div>
                            <span class="badge text-bg-light border">{{ $item['category_label'] }}</span>
                            <span class="fw-semibold ms-1">{{ $item['subject'] }}</span>
                        </div>
                        <span class="ai-badge ai-{{ $item['risk_level'] }}">{{ $item['score'] }}</span>
                    </div>
                    <ul class="ai-evidence mt-2">
                        @foreach ($item['evidence'] as $evidence)<li>{{ $evidence }}</li>@endforeach
                    </ul>
                    <div class="small mt-2"><b>建议：</b>{{ $item['action'] }}</div>
                    <div class="mt-2"><a class="btn btn-sm btn-outline-secondary" href="{{ $item['url'] }}">去处理</a></div>
                </div>
            @empty
                <div class="mes-card text-muted">本次扫描未发现需要处理的高风险项。</div>
            @endforelse
        </div>

        <div class="mes-card mt-3">
            <div class="fw-semibold mb-2">口径与边界</div>
            <div class="ai-note">{{ $payload['method'] ?? '' }}</div>
            <div class="ai-note mt-2">{{ $payload['boundary'] ?? '' }}</div>
            <div class="ai-note mt-2">数据时点：{{ $payload['generated_at'] ?? '—' }}</div>
        </div>
    @elseif ($insight->type === 'knowledge')
        <div class="mes-card mb-3">
            <div class="text-muted small mb-1">问题</div>
            <div class="fw-semibold mb-3">{{ $payload['question'] ?? '' }}</div>
            <div class="ai-answer">{{ $payload['answer'] ?? '' }}</div>
            <div class="ai-note mt-3">{{ $payload['boundary'] ?? '' }}</div>
        </div>
        <div class="mes-card">
            <div class="d-flex justify-content-between mb-2">
                <div class="fw-semibold">来源（{{ count($payload['sources'] ?? []) }}）</div>
                <span class="text-muted small">检索模式：{{ $payload['mode'] ?? 'local' }}</span>
            </div>
            @forelse ($payload['sources'] ?? [] as $source)
                <div class="ai-source">
                    <div class="d-flex justify-content-between gap-2">
                        <div class="fw-semibold">{{ $source['title'] }}</div>
                        <span class="badge text-bg-light border">{{ $source['type_label'] }}</span>
                    </div>
                    <div class="text-muted small">{{ $source['ref'] }}</div>
                    <div class="small mt-1">{{ $source['snippet'] }}</div>
                    @if (!empty($source['url']))<a class="small" href="{{ $source['url'] }}">打开记录</a>@endif
                </div>
            @empty
                <div class="text-muted small">没有命中来源。</div>
            @endforelse
        </div>
    @elseif ($insight->type === 'vision')
        @php($m = $payload['metrics'] ?? [])
        <div class="alert {{ ($m['diff_pct'] ?? 0) > 0.5 || ($m['max_diff'] ?? 0) > 60 || ($insight->score ?? 0) < 60 ? 'alert-danger' : (($insight->score ?? 0) < 80 ? 'alert-warning' : 'alert-success') }} small">
            <b>预检结论：{{ $payload['verdict'] ?? '—' }}</b> · 分数 {{ $insight->score }}。
            {{ $payload['boundary'] ?? '' }}
        </div>
        <div class="ai-split mb-3">
            <div class="mes-card">
                <div class="fw-semibold mb-2">检测图</div>
                <img class="ai-img" src="{{ route('mes.ai.assist.image', [$insight, 'check']) }}" alt="检测图">
            </div>
            @if (!empty($payload['reference_path']))
                <div class="mes-card">
                    <div class="fw-semibold mb-2">标准样图</div>
                    <img class="ai-img" src="{{ route('mes.ai.assist.image', [$insight, 'reference']) }}" alt="标准样图">
                </div>
            @endif
        </div>
        <div class="ai-metrics mb-3">
            <div class="ai-metric"><div class="v">{{ $m['width'] ?? '—' }}×{{ $m['height'] ?? '—' }}</div><div class="k">分辨率</div></div>
            <div class="ai-metric"><div class="v">{{ $m['brightness'] ?? '—' }}</div><div class="k">亮度 / 255</div></div>
            <div class="ai-metric"><div class="v">{{ $m['contrast'] ?? '—' }}</div><div class="k">对比度</div></div>
            <div class="ai-metric"><div class="v">{{ $m['sharpness'] ?? '—' }}</div><div class="k">清晰度</div></div>
            <div class="ai-metric"><div class="v">{{ $m['color_cast'] ?? '—' }}</div><div class="k">色偏</div></div>
            <div class="ai-metric"><div class="v">{{ $m['diff_pct'] !== null ? $m['diff_pct'] . '%' : '—' }}<span class="text-secondary" style="font-size:.72em"> / {{ $m['max_diff'] ?? '—' }}</span></div><div class="k">差异像素占比 / 最大差</div></div>
        </div>
        <div class="mes-card">
            <div class="fw-semibold mb-2">发现的问题</div>
            @if (!empty($payload['issues']))
                <ul class="mb-0">@foreach ($payload['issues'] as $issue)<li>{{ $issue }}</li>@endforeach</ul>
            @else
                <div class="text-muted small">未发现明显图像质量问题。</div>
            @endif
            @if (!empty($payload['regions']))
                <div class="mt-3 small"><b>差异集中区域：</b>
                    @foreach ($payload['regions'] as $region){{ $region['label'] }}（{{ $region['diff'] }}）@if (!$loop->last)、@endif @endforeach
                </div>
            @endif
            @if (!empty($payload['work_order_no']))
                <div class="mt-2 small">关联工单：<a href="/mes/work-orders/{{ $payload['work_order_id'] }}">{{ $payload['work_order_no'] }}</a></div>
            @endif
        </div>
    @endif

    <div class="mes-card mt-3">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
            <div>
                <div class="fw-semibold">处理确认</div>
                <div class="text-muted small">确认只表示已阅读/已安排，不会自动关闭业务异常。</div>
            </div>
            @if ($insight->isAcked())
                <div class="small text-success">{{ $insight->acked_by }} 于 {{ $insight->acked_at?->format('Y-m-d H:i') }} 确认：{{ $insight->ack_note }}</div>
            @endif
        </div>
        @unless ($insight->isAcked())
            <form method="post" action="{{ route('mes.ai.assist.ack', $insight) }}" class="row g-2 mt-2">
                @csrf
                <div class="col-md-9"><input class="form-control form-control-sm" name="ack_note" maxlength="300" placeholder="处理说明（可选），例如：已安排 3 号线优先补料"></div>
                <div class="col-md-3"><button class="btn btn-sm btn-primary w-100" type="submit">标记已阅</button></div>
            </form>
        @endunless
    </div>
@endsection
