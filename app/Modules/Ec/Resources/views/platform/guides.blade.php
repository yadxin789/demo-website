@extends('ec::layouts.app')
@section('title', '电商平台链接引导设置')
@section('content')
<div class="ec-page-head">
    <h1>电商平台链接引导设置</h1>
    <a href="{{ route('ec.platform.index') }}" class="btn btn-outline-secondary btn-sm">返回平台档案</a>
</div>

<div class="row g-3">
    @foreach ($presets as $preset)
        <div class="col-md-4">
            <div class="card ec-card h-100">
                <div class="card-header d-flex align-items-center gap-2">
                    <i class="fa-brands {{ $preset['icon'] }} text-primary"></i>
                    <span class="fw-bold">{{ $preset['name'] }}</span>
                </div>
                <div class="card-body">
                    <ol class="mb-3 ps-3">
                        @foreach ($preset['steps'] as $step)
                            <li class="mb-2">{{ $step }}</li>
                        @endforeach
                    </ol>
                    <a href="{{ $preset['url'] }}" target="_blank" rel="noopener" class="btn btn-sm btn-primary">
                        <i class="fa-solid fa-link me-1"></i>打开卖家平台引导页
                    </a>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="row g-3 mt-1">
    <div class="col-lg-5">
        <div class="card ec-card">
            <div class="card-header fw-bold">添加其它电商平台</div>
            <div class="card-body">
                <form method="POST" action="{{ route('ec.platform.guides.store') }}">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label">平台编码</label>
                        <input type="text" name="code" class="form-control" required maxlength="64" placeholder="other-platform">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">平台名称</label>
                        <input type="text" name="name" class="form-control" required maxlength="120" placeholder="其它电商平台">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">卖家平台 / 授权引导链接</label>
                        <input type="url" name="guide_url" class="form-control" maxlength="255" placeholder="https://example.com/seller">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">接入说明</label>
                        <textarea name="remark" class="form-control" rows="3" placeholder="填写凭证类型、授权步骤或同步范围说明"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">保存演示平台引导</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card ec-card">
            <div class="card-header fw-bold">已配置的自定义平台</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                    <tr>
                        <th>编码</th><th>平台</th><th>状态</th><th>说明</th><th class="text-end">操作</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($custom as $row)
                        <tr>
                            <td>{{ $row->code }}</td>
                            <td>{{ $row->name }}</td>
                            <td><span class="badge text-bg-success">启用</span></td>
                            <td>{{ $row->remark ?: '—' }}</td>
                            <td class="text-end">
                                <a class="btn btn-sm btn-outline-secondary" href="{{ route('ec.platform.show', $row->id) }}">查看</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-5">暂无自定义平台，可在左侧表单添加演示平台。</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
