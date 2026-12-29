@extends('erp::layouts.admin')

@section('title', 'BOM 工程 · ' . $bom->bom_code)

@section('content')
<div class="card mb-3">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between gap-3">
            <div>
                <div class="d-flex align-items-center gap-2">
                    <h5 class="mb-0 font-monospace">{{ $bom->bom_code }}</h5>
                    <span class="badge bg-{{ $bom->statusBadge() }}">{{ $bom->statusLabel() }}</span>
                    <span class="badge bg-light text-muted">v{{ $bom->version }}</span>
                    @if ($bom->validated_at)
                        <span class="badge bg-success-subtle text-success-emphasis" title="{{ $bom->validated_at }}">已校验</span>
                    @else
                        <span class="badge bg-secondary-subtle text-secondary-emphasis">未校验</span>
                    @endif
                </div>
                <div class="text-muted small mt-1">
                    {{ $bom->name ?: '-' }} · {{ $bom->productLabel() }} · 负责人 {{ $bom->owner->name ?? '-' }}
                    · 目标产量 {{ rtrim(rtrim(number_format((float) $bom->target_qty, 4, '.', ''), '0'), '.') }}
                    · 成本合计 <span class="fw-semibold text-body">{{ number_format($subtotal, 2) }}</span>
                    @if ($missing > 0) <span class="text-danger">（缺价 {{ $missing }} 行）</span> @endif
                </div>
                <div class="small text-muted mt-1">
                    条目 {{ $bom->lines->count() }} 行：
                    @foreach ($counts as $key => $count)
                        <span class="me-2">{{ \App\Modules\Erp\Support\BomCatalog::label($key) }} {{ $count }}</span>
                    @endforeach
                    · 健康 {{ $healthSummary['error'] }} 错误 / {{ $healthSummary['warn'] }} 警告
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2 align-items-start">
                @can('bom.edit')
                    @if ($bom->isEditable())
                        <form method="POST" action="{{ route('erp.bom.projects.validate', $bom) }}">@csrf<button class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-clipboard-check me-1"></i>校验</button></form>
                        <form method="POST" action="{{ route('erp.bom.projects.review', $bom) }}">@csrf<button class="btn btn-sm btn-outline-secondary">提交评审</button></form>
                        <form method="POST" action="{{ route('erp.bom.projects.snapshot', $bom) }}">@csrf<button class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-camera me-1"></i>快照</button></form>
                    @endif
                @endcan
                @can('bom.approve')
                    @if ($bom->isEditable())
                        <form method="POST" action="{{ route('erp.bom.projects.release', $bom) }}">@csrf<button class="btn btn-sm btn-success"><i class="fa-solid fa-rocket me-1"></i>发布</button></form>
                    @endif
                    @if ($bom->status === \App\Modules\Erp\Models\Bom\BomHeader::STATUS_RELEASED)
                        <form method="POST" action="{{ route('erp.bom.projects.reopen', $bom) }}">@csrf<button class="btn btn-sm btn-outline-warning">退回修改</button></form>
                    @endif
                    @if ($bom->status !== \App\Modules\Erp\Models\Bom\BomHeader::STATUS_ARCHIVED)
                        <form method="POST" action="{{ route('erp.bom.projects.archive', $bom) }}">@csrf<button class="btn btn-sm btn-outline-secondary">归档</button></form>
                    @endif
                @endcan
                <a href="{{ route('erp.bom.compare', $bom) }}" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-code-compare me-1"></i>版本对比</a>
                <a href="{{ route('erp.bom.exports.index', ['bom' => $bom->id]) }}" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-file-export me-1"></i>导出</a>
                <a href="{{ route('erp.bom.labels', $bom) }}" class="btn btn-sm btn-outline-secondary" target="_blank"><i class="fa-solid fa-tags me-1"></i>标签</a>
                @can('bom.import')
                    <a href="{{ route('erp.bom.import.engineering.create', $bom) }}" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-file-import me-1"></i>导入</a>
                @endcan
            </div>
        </div>
    </div>
</div>

<ul class="nav nav-pills flex-wrap gap-1 mb-3">
    @foreach (\App\Modules\Erp\Support\BomCatalog::CATEGORY_LABELS as $key => $label)
        <li class="nav-item">
            <a class="nav-link py-1 px-2 small {{ $tab === $key ? 'active' : '' }}" href="{{ route('erp.bom.projects.show', ['bom' => $bom, 'tab' => $key]) }}">
                {{ $label }} <span class="badge bg-light text-dark ms-1">{{ $counts[$key] ?? 0 }}</span>
            </a>
        </li>
    @endforeach
    <li class="nav-item"><a class="nav-link py-1 px-2 small {{ $tab === 'tree' ? 'active' : '' }}" href="{{ route('erp.bom.projects.show', ['bom' => $bom, 'tab' => 'tree']) }}">层级树</a></li>
    <li class="nav-item"><a class="nav-link py-1 px-2 small {{ $tab === 'cost' ? 'active' : '' }}" href="{{ route('erp.bom.projects.show', ['bom' => $bom, 'tab' => 'cost']) }}">成本</a></li>
    <li class="nav-item"><a class="nav-link py-1 px-2 small {{ $tab === 'health' ? 'active' : '' }}" href="{{ route('erp.bom.projects.show', ['bom' => $bom, 'tab' => 'health']) }}">健康 <span class="badge bg-danger ms-1">{{ $healthSummary['error'] }}</span></a></li>
    <li class="nav-item"><a class="nav-link py-1 px-2 small {{ $tab === 'versions' ? 'active' : '' }}" href="{{ route('erp.bom.projects.show', ['bom' => $bom, 'tab' => 'versions']) }}">版本/快照</a></li>
    <li class="nav-item"><a class="nav-link py-1 px-2 small {{ $tab === 'ecn' ? 'active' : '' }}" href="{{ route('erp.bom.projects.show', ['bom' => $bom, 'tab' => 'ecn']) }}">变更 ECN</a></li>
    <li class="nav-item"><a class="nav-link py-1 px-2 small {{ $tab === 'documents' ? 'active' : '' }}" href="{{ route('erp.bom.projects.show', ['bom' => $bom, 'tab' => 'documents']) }}">文档</a></li>
    <li class="nav-item"><a class="nav-link py-1 px-2 small {{ $tab === 'alternates' ? 'active' : '' }}" href="{{ route('erp.bom.projects.show', ['bom' => $bom, 'tab' => 'alternates']) }}">替代料</a></li>
</ul>

@if (in_array($tab, array_keys(\App\Modules\Erp\Support\BomCatalog::CATEGORY_LABELS), true))
    @include('erp::bom.projects.partials.items')
@elseif ($tab === 'tree')
    @include('erp::bom.projects.partials.tree')
@elseif ($tab === 'cost')
    @include('erp::bom.projects.partials.cost')
@elseif ($tab === 'health')
    @include('erp::bom.projects.partials.health')
@elseif ($tab === 'versions')
    @include('erp::bom.projects.partials.versions')
@elseif ($tab === 'ecn')
    @include('erp::bom.projects.partials.ecn')
@elseif ($tab === 'documents')
    @include('erp::bom.projects.partials.documents')
@elseif ($tab === 'alternates')
    @include('erp::bom.projects.partials.alternates')
@endif
@endsection

@if (in_array($tab, array_keys(\App\Modules\Erp\Support\BomCatalog::CATEGORY_LABELS), true))
@push('scripts')
<script>
(function () {
    const form = document.getElementById('bomItemForm');
    const modal = document.getElementById('bomItemModal');
    if (!form || !modal) return;
    const title = document.getElementById('bomItemModalTitle');
    const method = document.getElementById('bomItemMethod');
    const storeAction = @json(route('erp.bom.items.store', $bom));
    const updateTemplate = @json(route('erp.bom.items.update', ['item' => '__ID__']));

    function reset() {
        form.reset();
        form.action = storeAction;
        method.value = 'POST';
        title.textContent = '新增{{ \App\Modules\Erp\Support\BomCatalog::label($tab) }}条目';
        const materialId = form.querySelector('[name=material_id]');
        if (materialId) materialId.value = '';
    }

    modal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        if (!button || !button.dataset.values) { reset(); return; }
        const values = JSON.parse(button.dataset.values);
        reset();
        method.value = 'PUT';
        form.action = updateTemplate.replace('__ID__', values.id);
        title.textContent = '编辑 #' + values.line_no;
        Object.entries(values).forEach(([key, value]) => {
            const field = form.querySelector('[name="' + key + '"]');
            if (!field) return;
            if (field.type === 'checkbox') { field.checked = !!value; return; }
            field.value = value === null ? '' : value;
        });
    });

    const search = form.querySelector('[name=material_search]');
    const list = document.getElementById('materialOptions');
    const hidden = form.querySelector('[name=material_id]');
    if (search && list && hidden) {
        let timer = null;
        search.addEventListener('input', function () {
            clearTimeout(timer);
            const keyword = search.value.trim();
            hidden.value = '';
            if (keyword.length < 1) { list.innerHTML = ''; return; }
            timer = setTimeout(function () {
                fetch(@json(route('erp.bom.material-search')) + '?q=' + encodeURIComponent(keyword), { headers: { 'Accept': 'application/json' } })
                    .then((response) => response.json())
                    .then((payload) => {
                        list.innerHTML = '';
                        (payload.data || []).forEach((item) => {
                            const option = document.createElement('option');
                            option.value = item.code + ' · ' + item.name;
                            option.dataset.id = item.id;
                            list.appendChild(option);
                        });
                    })
                    .catch(() => {});
            }, 250);
        });
        search.addEventListener('change', function () {
            const option = Array.from(list.options).find((item) => item.value === search.value);
            if (option) hidden.value = option.dataset.id;
        });
    }
})();
</script>
@endpush
@endif
