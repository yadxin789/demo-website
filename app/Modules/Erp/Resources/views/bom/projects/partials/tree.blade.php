@php $categoryLabels = \App\Modules\Erp\Support\BomCatalog::CATEGORY_LABELS; @endphp

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>层级结构（{{ $bom->lines->count() }} 个节点）</span>
        <span class="small text-muted">父条目通过"父条目"字段挂接，最多展示 6 层缩进</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th style="width: 40%">层级 / 物料</th><th>子表</th><th>用量</th><th>位号</th><th>单价</th><th>金额</th><th>说明</th></tr>
                </thead>
                <tbody>
                    @forelse ($tree as $node)
                        @include('erp::bom.projects.partials.tree-node', ['node' => $node, 'categoryLabels' => $categoryLabels, 'costLines' => $costLines])
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">暂无条目。</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
