@extends('hr::layouts.app')

@section('title', 'AI 开通与设置')
@section('sub', '管理员配置 · 所有成员共用')

@section('content')
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="h6 mb-3">开通引导</div>
                    <ol class="small text-muted ps-3 mb-3">
                        <li class="mb-2">选择服务商：DeepSeek / 通义千问 / 豆包 / 腾讯混元，都是 OpenAI 兼容接口。</li>
                        <li class="mb-2">去服务商控制台创建 API Key（建议单独建子账号，便于按量核算）。</li>
                        <li class="mb-2">在右侧填名称、编码、API 地址、模型，粘贴 Key 保存，然后点“测试连接”。</li>
                    </ol>

                    <div class="alert {{ $configured ? 'alert-success' : 'alert-warning' }} small mb-0">
                        当前状态：{{ $configured ? '已开通，成员可以直接使用 AI 助手。' : '未开通，成员进入 AI 助手会看到开通引导页。' }}
                    </div>

                    <hr>
                    <div class="small text-muted">
                        Key 以加密列存储（模型层 encrypted），页面不回显明文；停用服务商即断开调用，不影响其它模块。
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div class="h6 mb-0">已接入的服务商（{{ $providers->count() }}）</div>
                        <button class="btn btn-sm btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#addProvider">新增</button>
                    </div>

                    @forelse ($providers as $p)
                        <div class="border rounded p-3 mb-3">
                            <form method="post" action="{{ route('hr.ai.settings.update', ['provider' => $p->id]) }}">
                                @csrf @method('put')
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <b>{{ $p->name }}</b>
                                    <span class="badge {{ $p->status ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $p->status ? '启用' : '停用' }}</span>
                                </div>
                                <div class="row g-2">
                                    <div class="col-md-6"><label class="form-label small">显示名称</label><input class="form-control form-control-sm" name="name" value="{{ $p->name }}" required></div>
                                    <div class="col-md-6"><label class="form-label small">编码</label><input class="form-control form-control-sm" name="provider_code" value="{{ $p->provider_code }}" required></div>
                                    <div class="col-md-8"><label class="form-label small">API 地址</label><input class="form-control form-control-sm" name="api_base" value="{{ $p->api_base }}" required></div>
                                    <div class="col-md-4"><label class="form-label small">模型</label><input class="form-control form-control-sm" name="model" value="{{ $p->model }}" required></div>
                                    <div class="col-12">
                                        <label class="form-label small">API Key（留空表示不修改）</label>
                                        <input class="form-control form-control-sm" name="api_key" placeholder="已保存的 Key 不回显">
                                    </div>
                                </div>
                                <button class="btn btn-sm btn-primary mt-3" type="submit">保存</button>
                            </form>
                            <div class="d-flex gap-2 mt-2">
                                <form method="post" action="{{ route('hr.ai.settings.toggle', ['provider' => $p->id]) }}">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-secondary" type="submit">{{ $p->status ? '停用' : '启用' }}</button>
                                </form>
                                <form method="post" action="{{ route('hr.ai.settings.test', ['provider' => $p->id]) }}">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-success" type="submit">测试连接</button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <div class="text-muted small mb-3">还没有服务商，点「新增」开始。</div>
                    @endforelse

                    <div class="collapse" id="addProvider">
                        <form method="post" action="{{ route('hr.ai.settings.store') }}" class="border rounded p-3 bg-light">
                            @csrf
                            <div class="h6 mb-2">新增服务商</div>
                            <div class="row g-2">
                                <div class="col-md-6"><label class="form-label small">显示名称</label><input class="form-control form-control-sm" name="name" placeholder="DeepSeek" required></div>
                                <div class="col-md-6"><label class="form-label small">编码</label><input class="form-control form-control-sm" name="provider_code" placeholder="deepseek" required></div>
                                <div class="col-md-8"><label class="form-label small">API 地址</label><input class="form-control form-control-sm" name="api_base" value="https://api.deepseek.com/v1" required></div>
                                <div class="col-md-4"><label class="form-label small">模型</label><input class="form-control form-control-sm" name="model" value="deepseek-chat" required></div>
                                <div class="col-12"><label class="form-label small">API Key</label><input class="form-control form-control-sm" name="api_key" required></div>
                            </div>
                            <button class="btn btn-sm btn-primary mt-3" type="submit">保存并启用</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
