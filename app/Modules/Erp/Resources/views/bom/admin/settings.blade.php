@extends('erp::layouts.admin')

@section('title', 'BOM 设置')

@section('content')
<form method="POST" action="{{ route('erp.bom.admin.settings.save') }}">
    @csrf
    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">通用</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-6">
                            <label class="form-label small">文档大小上限 (MB)</label>
                            <input name="documents.max_mb" type="number" min="1" max="200" class="form-control form-control-sm" value="{{ $settings['documents.max_mb'] }}">
                        </div>
                        <div class="col-6">
                            <label class="form-label small">文档保留天数</label>
                            <input name="documents.retention_days" type="number" min="1" max="3650" class="form-control form-control-sm" value="{{ $settings['documents.retention_days'] }}">
                        </div>
                        <div class="col-6">
                            <label class="form-label small">标签默认模板</label>
                            <select name="labels.default_template" class="form-select form-select-sm">
                                @foreach (['70x50' => '70 × 50 mm', '60x40' => '60 × 40 mm', '50x30' => '50 × 30 mm'] as $value => $label)
                                    <option value="{{ $value }}" @selected($settings['labels.default_template'] === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small">默认打印份数</label>
                            <input name="labels.copies" type="number" min="1" max="5" class="form-control form-control-sm" value="{{ $settings['labels.copies'] }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label small">检索方式</label>
                            <select name="search.driver" class="form-select form-select-sm">
                                <option value="like" @selected($settings['search.driver'] === 'like')>LIKE 模糊匹配（SQLite 默认）</option>
                                <option value="fulltext" @selected($settings['search.driver'] === 'fulltext')>数据库全文索引（MySQL 部署后启用）</option>
                            </select>
                            <div class="form-text">SQLite 演示环境用 LIKE；切到 MySQL 后可改全文。</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">功能开关</div>
                <div class="card-body">
                    @foreach ([
                        'features.alternates' => '替代料组',
                        'features.ecn' => 'ECN 变更与升版',
                        'features.specs' => '规格书检查（健康检查项）',
                        'features.quotes' => '阶梯报价与成本核算',
                        'features.material_library' => '物料库',
                        'features.excel_export' => 'Excel / CSV 导出',
                    ] as $key => $label)
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" name="{{ $key }}" value="1" id="switch-{{ $loop->index }}" @checked($settings[$key] === '1')>
                            <label class="form-check-label small" for="switch-{{ $loop->index }}">{{ $label }}</label>
                        </div>
                    @endforeach
                    <div class="alert alert-light border small mb-0 mt-3">
                        关闭某项功能只影响入口与检查项，历史数据不删除。
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="mt-3 d-flex gap-2">
        <button class="btn btn-primary btn-sm">保存设置</button>
        <a href="{{ route('erp.bom.admin.categories') }}" class="btn btn-outline-secondary btn-sm">分类目录</a>
        <a href="{{ route('erp.bom.admin.coding') }}" class="btn btn-outline-secondary btn-sm">编码规则</a>
        <a href="{{ route('erp.bom.admin.templates') }}" class="btn btn-outline-secondary btn-sm">模板 DSL</a>
    </div>
</form>
@endsection
