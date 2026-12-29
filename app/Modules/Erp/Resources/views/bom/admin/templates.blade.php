@extends('erp::layouts.admin')

@section('title', 'BOM 物料模板')

@section('content')
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header">模板（{{ $templates->count() }}）</div>
            <div class="card-body">
                @forelse ($templates as $template)
                    <div class="border rounded p-2 mb-3">
                        <div class="d-flex justify-content-between">
                            <div>
                                <span class="fw-semibold">{{ $template->name }}</span>
                                <span class="badge bg-light text-muted">v{{ $template->version }}</span>
                                <span class="badge bg-{{ $template->is_builtin ? 'secondary' : 'primary' }}">{{ $template->is_builtin ? '内置' : '自定义' }}</span>
                            </div>
                            <span class="small text-muted">{{ $template->category_key ?: '通用' }} · {{ count($template->fields()) }} 个字段</span>
                        </div>
                        <div class="small text-muted mt-1">
                            @foreach (collect($template->fields())->take(8) as $field)
                                <span class="me-2">{{ $field['label'] ?? ($field['fieldId'] ?? '?') }}@if (isset($field['unit']))({{ $field['unit'] }})@endif</span>
                            @endforeach
                            @if (count($template->fields()) > 8) … @endif
                        </div>
                        <details class="mt-2">
                            <summary class="small text-primary">查看 JSON / 校验参数</summary>
                            <pre class="small bg-light p-2 mt-2" style="max-height: 200px; overflow: auto">{{ json_encode($template->schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                            <form class="row g-2" method="POST" action="{{ route('erp.bom.admin.templates.validate', $template) }}">
                                @csrf
                                <div class="col-9">
                                    <input name="parameters" class="form-control form-control-sm" placeholder='{"vf":"0.7","if":"10"}'>
                                </div>
                                <div class="col-3"><button class="btn btn-outline-primary btn-sm w-100">校验参数</button></div>
                            </form>
                        </details>
                    </div>
                @empty
                    <p class="text-muted small mb-0">还没有模板。</p>
                @endforelse
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header">自定义模板</div>
            <div class="card-body">
                <form method="POST" action="{{ route('erp.bom.admin.templates.store') }}">
                    @csrf
                    <div class="row g-2">
                        <div class="col-8"><label class="form-label small">名称</label><input name="name" class="form-control form-control-sm" required maxlength="128"></div>
                        <div class="col-4"><label class="form-label small">版本</label><input name="version" class="form-control form-control-sm" value="1.0.0"></div>
                        <div class="col-12">
                            <label class="form-label small">适用子表</label>
                            <select name="category_key" class="form-select form-select-sm">
                                <option value="">通用</option>
                                @foreach ($categories as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small">Schema JSON（必须含 fields）</label>
                            <textarea name="schema" rows="8" class="form-control form-control-sm font-monospace" required>{"fields":[{"fieldId":"vf","label":"正向压降","unit":"V","type":"number","required":true,"min":0,"max":1.5,"warnHigh":0.9}]}</textarea>
                        </div>
                    </div>
                    <button class="btn btn-primary btn-sm w-100 mt-2">保存模板</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
