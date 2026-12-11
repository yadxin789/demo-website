@extends('ec::layouts.app')

@section('title', 'AI 开通与设置')

@section('content')
<div class="container-fluid">
    <div class="row justify-content-center">
        <div class="col-lg-11">
            <h1 class="mb-4">AI 开通与设置</h1>

            <div class="card mb-3">
                <div class="card-header bg-white fw-bold">当前生效配置</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <div class="small text-muted">状态</div>
                            <div><span class="badge bg-success">已开通 · 本地演示</span></div>
                        </div>
                        <div class="col-md-3">
                            <div class="small text-muted">回答引擎</div>
                            <div class="fw-bold">EC 本地规则引擎</div>
                        </div>
                        <div class="col-md-3">
                            <div class="small text-muted">可导入对象</div>
                            <div class="fw-bold">{{ count($fields) }} 类</div>
                        </div>
                        <div class="col-md-3">
                            <div class="small text-muted">外部模型</div>
                            <div class="fw-bold">未接入</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header bg-white fw-bold">① 导入四步走</div>
                <div class="card-body">
                    <ol class="small mb-0 ps-3">
                        <li class="mb-2"><strong>整理源表</strong>：一行一个人/部门/岗位，不要合并单元格，表头写清含义。</li>
                        <li class="mb-2"><strong>生成提示词</strong>：复制下方的提示词模板，把源表内容一起发给 AI 助手。</li>
                        <li class="mb-2"><strong>校验结果</strong>：检查编码唯一、部门能对上、角色标识存在；不确定的字段留空而不是编造。</li>
                        <li><strong>落库导入</strong>：把校验后的 CSV 交给系统管理员，按用户 → 部门 → 岗位 → 角色的顺序导入。</li>
                    </ol>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header bg-white fw-bold">② 本系统可导入的字段</div>
                <div class="table-responsive">
                    <table class="table table-striped mb-0">
                        <thead>
                            <tr>
                                <th style="width:120px;">对象</th>
                                <th>字段</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($fields as $entity => $cols)
                                <tr>
                                    <td>{{ $entity }}</td>
                                    <td class="small font-monospace text-muted">{{ $cols ? implode(', ', $cols) : '该产品未启用此对象' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="card-footer small text-muted">导入只影响账号与组织，不写入任何业务单据。</div>
            </div>

            <div class="card">
                <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                    <span>③ 提示词模板</span>
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="copyPrompt()">复制</button>
                </div>
                <div class="card-body">
                    <textarea id="promptBox" class="form-control font-monospace" rows="16" readonly>{{ $prompt }}</textarea>
                    <div class="small text-muted mt-2" id="copyTip"></div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function copyPrompt() {
        var box = document.getElementById('promptBox');
        box.select();
        box.setSelectionRange(0, 99999);
        try {
            navigator.clipboard.writeText(box.value);
        } catch (e) {
            document.execCommand('copy');
        }
        document.getElementById('copyTip').textContent = '已复制到剪贴板';
    }
</script>
@endpush
