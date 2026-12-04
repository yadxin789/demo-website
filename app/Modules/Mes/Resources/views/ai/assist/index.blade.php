@extends('mes::layouts.app')

@section('title', 'AI 辅助')
@section('sub', '规则化分析 · 本地可解释 · 不自动执行')

@push('styles')
<style>
    .ai-kpis { display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:12px; }
    .ai-kpi { background:#fff; border:1px solid #e9eef5; border-radius:12px; padding:14px 16px; min-width:0; }
    .ai-kpi .n { font-size:26px; font-weight:700; line-height:1.1; color:#16233f; }
    .ai-kpi .l { font-size:12px; color:#7c8aa0; margin-top:4px; }
    .ai-grid { display:grid; grid-template-columns:repeat(2, minmax(0,1fr)); gap:14px; }
    .ai-grid > * { min-width:0; }
    .ai-card { background:#fff; border:1px solid #e9eef5; border-radius:14px; padding:18px; height:100%; display:flex; flex-direction:column; }
    .ai-ico { width:40px; height:40px; border-radius:11px; display:grid; place-items:center; font-size:17px; flex:none; }
    .ai-badge { font-size:11px; padding:3px 8px; border-radius:999px; font-weight:600; white-space:nowrap; }
    .ai-critical { background:#fde8e8; color:#b42318; }
    .ai-high { background:#fff0e0; color:#b54708; }
    .ai-medium { background:#fff7d6; color:#8a6100; }
    .ai-low { background:#e9f7ef; color:#117a45; }
    .ai-info { background:#eef4ff; color:#2557a7; }
    .ai-latest { background:#f8fafc; border:1px dashed #dfe7f1; border-radius:10px; padding:10px 12px; font-size:12px; color:#5d6b80; }
    .ai-card .desc { font-size:12px; color:#7c8aa0; line-height:1.6; }
    .ai-card .foot { margin-top:auto; padding-top:12px; display:flex; gap:8px; flex-wrap:wrap; }
    .ai-recent td { vertical-align:middle; }
    .ai-empty { color:#8a97a8; font-size:12px; }
    @media (max-width: 900px) {
        .ai-kpis { grid-template-columns:repeat(2, minmax(0,1fr)); }
        .ai-grid { grid-template-columns:1fr; }
    }
    @media (max-width: 480px) {
        .ai-kpis { grid-template-columns:1fr 1fr; }
        .ai-kpi .n { font-size:21px; }
    }
</style>
@endpush

@section('content')
    <div class="ai-kpis mb-3">
        <div class="ai-kpi"><div class="n">{{ $overview['unacked'] }}</div><div class="l">未处理分析</div></div>
        <div class="ai-kpi"><div class="n" style="color:#b42318">{{ $overview['high'] }}</div><div class="l">未处理高风险</div></div>
        <div class="ai-kpi"><div class="n">{{ $overview['today'] }}</div><div class="l">今日生成</div></div>
        <div class="ai-kpi"><div class="n">{{ $overview['total'] }}</div><div class="l">累计分析单</div></div>
    </div>

    <div class="alert alert-light border small mb-3">
        <b>使用边界：</b>AI 辅助只做「读数据、给建议、标风险」，不会自动下达工单、停机、判检或改库存。所有结论都带证据与数据时点，需由计划员/班组长/质检员/设备工程师复核。
    </div>

    <div class="ai-grid">
        <div class="ai-card">
            <div class="d-flex gap-3 align-items-start">
                <div class="ai-ico" style="background:#eef4ff;color:#2563eb"><i class="fa-solid fa-calendar-days"></i></div>
                <div class="flex-grow-1">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <div class="fw-semibold">排产建议</div>
                        @if ($canSchedule)<span class="badge text-bg-light border">可生成</span>@endif
                    </div>
                    <div class="desc mt-1">按交期、优先级、进度、缺料、工作中心负载与近期不良给待排工单打分，输出先后顺序与动作建议。</div>
                </div>
            </div>
            @php($s = $overview['latest']['schedule'] ?? null)
            <div class="ai-latest mt-3">
                @if ($s)
                    <div class="d-flex justify-content-between gap-2">
                        <a class="fw-semibold text-decoration-none" href="{{ route('mes.ai.assist.show', $s) }}">{{ $s->title }}</a>
                        <span class="ai-badge ai-{{ $s->risk_level }}">{{ $s->riskLabel() }}</span>
                    </div>
                    <div class="mt-1">{{ $s->summary }}</div>
                    <div class="mt-1">生成：{{ $s->generated_at?->format('m-d H:i') }} · {{ $s->generated_by }}</div>
                @else
                    <div class="ai-empty">还没有排产分析。点击下方按钮生成。</div>
                @endif
            </div>
            <div class="foot">
                @if ($canSchedule)
                    <form method="post" action="{{ route('mes.ai.assist.schedule') }}">
                        @csrf
                        <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-wand-magic-sparkles me-1"></i>生成排产建议</button>
                    </form>
                @endif
                @if ($s)<a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.ai.assist.show', $s) }}">查看结论</a>@endif
            </div>
        </div>

        <div class="ai-card">
            <div class="d-flex gap-3 align-items-start">
                <div class="ai-ico" style="background:#fff4e8;color:#c2410c"><i class="fa-solid fa-triangle-exclamation"></i></div>
                <div class="flex-grow-1">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <div class="fw-semibold">异常预测</div>
                        @if ($canAnomaly)<span class="badge text-bg-light border">可扫描</span>@endif
                    </div>
                    <div class="desc mt-1">汇总设备健康、SPC 未确认告警、安灯未关闭呼叫与 3 天内到期工单，按风险分排序。</div>
                </div>
            </div>
            @php($a = $overview['latest']['anomaly'] ?? null)
            <div class="ai-latest mt-3">
                @if ($a)
                    <div class="d-flex justify-content-between gap-2">
                        <a class="fw-semibold text-decoration-none" href="{{ route('mes.ai.assist.show', $a) }}">{{ $a->title }}</a>
                        <span class="ai-badge ai-{{ $a->risk_level }}">{{ $a->riskLabel() }}</span>
                    </div>
                    <div class="mt-1">{{ $a->summary }}</div>
                    <div class="mt-1">生成：{{ $a->generated_at?->format('m-d H:i') }} · {{ $a->generated_by }}</div>
                @else
                    <div class="ai-empty">还没有异常扫描。点击下方按钮生成。</div>
                @endif
            </div>
            <div class="foot">
                @if ($canAnomaly)
                    <form method="post" action="{{ route('mes.ai.assist.anomaly') }}">
                        @csrf
                        <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-radar me-1"></i>运行异常扫描</button>
                    </form>
                @endif
                @if ($a)<a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.ai.assist.show', $a) }}">查看结论</a>@endif
            </div>
        </div>

        <div class="ai-card">
            <div class="d-flex gap-3 align-items-start">
                <div class="ai-ico" style="background:#eefaf3;color:#0f8a52"><i class="fa-solid fa-book-open-reader"></i></div>
                <div class="flex-grow-1">
                    <div class="fw-semibold">知识问答</div>
                    <div class="desc mt-1">检索受控 SOP、批次/召回、工单、设备与质量实时数据，回答带来源摘录；不调用外部模型。</div>
                </div>
            </div>
            @php($k = $overview['latest']['knowledge'] ?? null)
            <div class="ai-latest mt-3">
                @if ($k)
                    <a class="fw-semibold text-decoration-none" href="{{ route('mes.ai.assist.show', $k) }}">{{ $k->title }}</a>
                    <div class="mt-1">{{ $k->summary }}</div>
                    <div class="mt-1">来源 {{ $k->source_count }} 条 · {{ $k->generated_at?->format('m-d H:i') }}</div>
                @else
                    <div class="ai-empty">还没有问答记录，先问一个工艺或批次问题。</div>
                @endif
            </div>
            <div class="foot">
                @if ($canKnowledge)
                    <form method="post" action="{{ route('mes.ai.assist.knowledge') }}" class="d-flex gap-2 w-100">
                        @csrf
                        <input class="form-control form-control-sm" name="question" maxlength="500" required placeholder="例如：SMT 钢网张力要求是多少？">
                        <button class="btn btn-sm btn-primary flex-shrink-0" type="submit">提问</button>
                    </form>
                @endif
            </div>
        </div>

        <div class="ai-card">
            <div class="d-flex gap-3 align-items-start">
                <div class="ai-ico" style="background:#f4efff;color:#6941c6"><i class="fa-solid fa-camera-retro"></i></div>
                <div class="flex-grow-1">
                    <div class="fw-semibold">视觉质检</div>
                    <div class="desc mt-1">上传检测图，检查分辨率、曝光、对比度、清晰度与色偏；可附标准样做像素差异比对。只做预检，不做缺陷分类。</div>
                </div>
            </div>
            @php($v = $overview['latest']['vision'] ?? null)
            <div class="ai-latest mt-3">
                @if ($v)
                    <div class="d-flex justify-content-between gap-2">
                        <a class="fw-semibold text-decoration-none" href="{{ route('mes.ai.assist.show', $v) }}">{{ $v->title }}</a>
                        <span class="ai-badge ai-{{ $v->risk_level }}">{{ $v->score }}</span>
                    </div>
                    <div class="mt-1">{{ $v->summary }}</div>
                @else
                    <div class="ai-empty">还没有视觉预检记录。</div>
                @endif
            </div>
            <div class="foot">
                @if ($canVision)
                    <a class="btn btn-sm btn-primary" href="{{ route('mes.ai.assist.vision') }}"><i class="fa-solid fa-upload me-1"></i>上传图片预检</a>
                @endif
                @if ($v)<a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.ai.assist.show', $v) }}">查看结果</a>@endif
            </div>
        </div>
    </div>

    <div class="mes-card mt-3">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div>
                <div class="fw-semibold">最近分析</div>
                <div class="text-muted small">每张分析单都是当时数据快照，可回溯、可确认</div>
            </div>
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.ai.chat') }}">去 AI 助手对话</a>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle ai-recent mb-0">
                <thead><tr><th>单号</th><th>类型</th><th>结论</th><th>风险</th><th>分数</th><th>生成</th><th>状态</th><th></th></tr></thead>
                <tbody>
                @forelse ($overview['recent'] as $row)
                    <tr>
                        <td class="text-nowrap"><a href="{{ route('mes.ai.assist.show', $row) }}">{{ $row->insight_no }}</a></td>
                        <td class="text-nowrap">{{ $row->typeLabel() }}</td>
                        <td style="min-width:260px">{{ \Illuminate\Support\Str::limit($row->title, 46) }}</td>
                        <td><span class="ai-badge ai-{{ $row->risk_level }}">{{ $row->riskLabel() }}</span></td>
                        <td>{{ $row->score !== null ? $row->score : '—' }}</td>
                        <td class="text-nowrap text-muted small">{{ $row->generated_at?->format('m-d H:i') }}<br>{{ $row->generated_by }}</td>
                        <td class="text-nowrap">{!! $row->isAcked() ? '<span class="text-success">已阅</span>' : '<span class="text-warning">待处理</span>' !!}</td>
                        <td><a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.ai.assist.show', $row) }}">查看</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-3">还没有分析记录。</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
