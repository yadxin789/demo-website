@extends('mes::layouts.app')

@section('title', '视觉质检预检')
@section('sub', '图像质量 + 标准样差异 · 不做缺陷分类')

@push('styles')
<style>
    .vs-grid { display:grid; grid-template-columns:1.1fr .9fr; gap:14px; }
    .vs-grid > * { min-width:0; }
    .vs-drop { border:1px dashed #cfdaea; border-radius:12px; padding:16px; background:#fbfcfe; }
    .vs-tip { font-size:12px; color:#7c8aa0; line-height:1.75; }
    .ai-badge { font-size:11px; padding:3px 8px; border-radius:999px; font-weight:600; }
    .ai-critical { background:#fde8e8; color:#b42318; }
    .ai-high { background:#fff0e0; color:#b54708; }
    .ai-medium { background:#fff7d6; color:#8a6100; }
    .ai-low { background:#e9f7ef; color:#117a45; }
    @media (max-width: 900px) { .vs-grid { grid-template-columns:1fr; } }
</style>
@endpush

@section('content')
    <div class="alert alert-light border small mb-3">
        <b>能力边界：</b>本页用规则化图像指标做预检——分辨率、亮度、对比度、清晰度、色偏，并可附标准样做像素差异比对。它不识别具体缺陷类型，也不能代替质检员按 AQL/检验规范判定；结论只用于决定「这张图能不能用、要不要复拍/复检」。
    </div>

    <div class="vs-grid">
        <div class="mes-card">
            <div class="fw-semibold mb-2">上传检测图</div>
            @if ($errors->any())
                <div class="alert alert-danger small py-2">
                    @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
                </div>
            @endif
            <form method="post" action="{{ route('mes.ai.assist.vision.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="vs-drop mb-3">
                    <label class="form-label small fw-semibold">检测图（必填）</label>
                    <input class="form-control form-control-sm" type="file" name="image" accept="image/jpeg,image/png,image/webp" required>
                    <div class="vs-tip mt-1">JPG / PNG / WEBP，≤5MB；建议正对拍摄、画面占满、光线均匀。</div>
                </div>
                <div class="vs-drop mb-3">
                    <label class="form-label small fw-semibold">标准样图（可选）</label>
                    <input class="form-control form-control-sm" type="file" name="reference" accept="image/jpeg,image/png,image/webp">
                    <div class="vs-tip mt-1">附标准样后，会按同尺寸灰度对比计算差异率与差异集中区域；拍摄角度和距离应尽量一致。</div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">关联工单（可选）</label>
                    <select class="form-select form-select-sm" name="work_order_id">
                        <option value="">不关联</option>
                        @foreach ($orders as $order)
                            <option value="{{ $order->id }}" @selected(old('work_order_id') == $order->id)>{{ $order->order_no }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn btn-primary w-100" type="submit"><i class="fa-solid fa-magnifying-glass me-1"></i>开始预检</button>
            </form>
        </div>

        <div class="mes-card">
            <div class="fw-semibold mb-2">判读口径</div>
            <div class="vs-tip">
                <p class="mb-2"><b>分数 ≥80</b>：图像质量可用，标准样差异像素占比 ≤0.5% 且最大像素差 ≤60，结论「合格（预检）」。</p>
                <p class="mb-2"><b>60–79</b>：存在偏暗/过曝/模糊/差异偏大等问题，结论「需复检」，建议补光、对焦或重拍。</p>
                <p class="mb-2"><b>&lt;60</b>：图像不可用或与标准样差异明显，结论「不合格（预检）」。</p>
                <hr>
                <p class="mb-0">像素差异只反映「看起来不一样」，可能是真实缺陷，也可能是角度、反光、脏污或色温造成的。系统不会自动判废，也不会写检验单。</p>
            </div>
            <a class="btn btn-sm btn-outline-secondary mt-3" href="{{ route('mes.ai.assist.index') }}">返回 AI 辅助</a>
        </div>
    </div>

    <div class="mes-card mt-3">
        <div class="fw-semibold mb-2">最近预检</div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>单号</th><th>结论</th><th>分数</th><th>风险</th><th>关联工单</th><th>生成</th><th></th></tr></thead>
                <tbody>
                @forelse ($recent as $row)
                    <tr>
                        <td><a href="{{ route('mes.ai.assist.show', $row) }}">{{ $row->insight_no }}</a></td>
                        <td>{{ $row->title }}</td>
                        <td>{{ $row->score }}</td>
                        <td><span class="ai-badge ai-{{ $row->risk_level }}">{{ $row->riskLabel() }}</span></td>
                        <td>{{ $row->payload['work_order_no'] ?? '—' }}</td>
                        <td class="text-muted small text-nowrap">{{ $row->generated_at?->format('m-d H:i') }} · {{ $row->generated_by }}</td>
                        <td><a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.ai.assist.show', $row) }}">查看</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-3">还没有视觉预检记录。</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
