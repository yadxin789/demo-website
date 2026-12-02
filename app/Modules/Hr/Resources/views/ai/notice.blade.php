@extends('hr::layouts.app')

@section('title', 'AI 助手')
@section('sub', '尚未开通 · 三步启用')

@section('content')
    <div class="card border-0 shadow-sm">
        <div class="card-body p-4">
            <div class="d-flex align-items-center gap-3 mb-3">
                <span class="d-grid place-items-center" style="width:44px;height:44px;border-radius:12px;background:#eef4ff;color:#2563eb;display:grid;place-items:center">
                    <i class="fa-solid fa-robot"></i>
                </span>
                <div>
                    <div class="h5 mb-0">AI 智能助手还没开通</div>
                    <div class="text-muted small">开通后，所有成员都能用自然语言查询人力数据、生成文档草稿。</div>
                </div>
            </div>

            <div class="alert alert-light border">
                <b>开通只需要三步：</b>
                <div class="mt-2 small text-muted">
                    1. 选择服务商（DeepSeek / 通义千问 / 豆包 / 腾讯混元）<br>
                    2. 在服务商控制台申请 API Key<br>
                    3. 在「AI 开通与设置」里填地址、模型与 Key，点“测试连接”
                </div>
            </div>

            <div class="row g-3 mb-4">
                @foreach ([
                    ['DeepSeek（深度求索）', '输入 ¥1/百万 token，性价比高', '推荐首选'],
                    ['通义千问（阿里云）', '阿里云生态，稳定性好', '有免费额度'],
                    ['豆包（字节跳动）', '火山引擎生态，视觉能力强', '有体验额度'],
                    ['腾讯混元', 'Lite 模型可免费调用', '低成本试水'],
                ] as $p)
                    <div class="col-md-6">
                        <div class="border rounded p-3 h-100">
                            <div class="d-flex justify-content-between align-items-center">
                                <b>{{ $p[0] }}</b>
                                <span class="badge text-bg-light">{{ $p[2] }}</span>
                            </div>
                            <div class="text-muted small mt-1">{{ $p[1] }}</div>
                        </div>
                    </div>
                @endforeach
            </div>

            @if ($isAdmin)
                <a class="btn btn-primary" href="{{ route('hr.ai.settings') }}">
                    <i class="fa-solid fa-gear me-1"></i> 去「AI 开通与设置」
                </a>
            @else
                <div class="text-muted small">AI 由系统管理员统一开通。开通后本页会直接进入对话，无需再配置。</div>
            @endif
        </div>
    </div>
@endsection
