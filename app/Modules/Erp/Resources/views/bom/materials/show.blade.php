@extends('erp::layouts.admin')

@section('title', '物料 · ' . $material->material_code)

@section('content')
<div class="card mb-3">
    <div class="card-body">
        <div class="d-flex justify-content-between">
            <div>
                <h5 class="mb-1 font-monospace">{{ $material->material_code }}</h5>
                <div>{{ $material->name }} <span class="text-muted small">{{ $material->spec }}</span></div>
                <div class="small text-muted mt-1">
                    大类 {{ $material->category_code ?? '-' }} · 单位 {{ $material->unit }} · 封装 {{ $material->package ?? '-' }}
                    · 标准成本 {{ number_format((float) $material->cost_price, 4) }} · 状态 {{ (int) $material->status === 1 ? '启用' : '停用' }}
                </div>
            </div>
            <a href="{{ route('erp.bom.materials.index') }}" class="btn btn-sm btn-outline-secondary align-self-start">返回物料库</a>
        </div>
        <div class="mt-2">
            @foreach ($material->mpns as $mpn)
                <span class="badge bg-light text-dark me-1">
                    {{ $mpn->mpn }}
                    @if ($mpn->manufacturer) · {{ $mpn->manufacturer }} @endif
                    @if ($mpn->is_primary) <i class="fa-solid fa-star text-warning"></i> @endif
                </span>
            @endforeach
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card mb-3">
            <div class="card-header">被引用（{{ $usages->count() }} 行）</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="table-light"><tr><th>工程</th><th>版本</th><th>行</th><th>子表</th><th>用量</th></tr></thead>
                    <tbody>
                        @forelse ($usages as $line)
                            <tr>
                                <td class="small">
                                    @if ($line->bomHeader)
                                        <a href="{{ route('erp.bom.projects.show', ['bom' => $line->bomHeader, 'tab' => $line->category]) }}" class="text-decoration-none">{{ $line->bomHeader->bom_code }}</a>
                                    @endif
                                </td>
                                <td class="small">{{ $line->bomHeader->version ?? '-' }}</td>
                                <td class="small">{{ $line->line_no }}</td>
                                <td class="small">{{ $categoryLabels[$line->category] ?? $line->category }}</td>
                                <td class="small">{{ (float) $line->qty_per }} {{ $line->unit }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-3">没有被任何 BOM 引用。</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header">文档（{{ $documents->count() }}）</div>
            <ul class="list-group list-group-flush">
                @forelse ($documents as $document)
                    <li class="list-group-item d-flex justify-content-between small">
                        <span>{{ $document->title }} <span class="text-muted">· {{ $document->categoryLabel() }}</span></span>
                        <a href="{{ route('erp.bom.documents.download', $document) }}" class="text-decoration-none">下载</a>
                    </li>
                @empty
                    <li class="list-group-item text-muted small">暂无文档。</li>
                @endforelse
            </ul>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header">阶梯报价（{{ $quoteTiers->count() }} 档）</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="table-light"><tr><th>MOQ</th><th>单价</th><th>供应商</th><th>SPN</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($quoteTiers as $tier)
                            <tr>
                                <td class="small">{{ (float) $tier->moq }}</td>
                                <td class="small">{{ number_format((float) $tier->unit_price, 4) }} {{ $tier->currency }}</td>
                                <td class="small">{{ $tier->supplier->name ?? '-' }}</td>
                                <td class="small">{{ $tier->spn ?? '-' }}</td>
                                <td>
                                    @can('bom.edit')
                                        <form method="POST" action="{{ route('erp.bom.materials.tiers.destroy', $tier) }}">@csrf @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-xmark"></i></button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-3">还没有报价，成本会记为"缺价"。</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @can('bom.edit')
                <div class="card-body border-top">
                    <form class="row g-2" method="POST" action="{{ route('erp.bom.materials.tiers.store', $material) }}">
                        @csrf
                        <div class="col-6"><input name="moq" type="number" step="0.0001" min="0.0001" class="form-control form-control-sm" placeholder="MOQ" required></div>
                        <div class="col-6"><input name="unit_price" type="number" step="0.000001" min="0" class="form-control form-control-sm" placeholder="单价" required></div>
                        <div class="col-6"><input name="spn" class="form-control form-control-sm" placeholder="供应商料号"></div>
                        <div class="col-6"><input name="currency" class="form-control form-control-sm" value="CNY" maxlength="8"></div>
                        <div class="col-6"><input name="valid_from" type="date" class="form-control form-control-sm"></div>
                        <div class="col-6"><input name="valid_to" type="date" class="form-control form-control-sm"></div>
                        <div class="col-12"><button class="btn btn-primary btn-sm w-100">新增档位</button></div>
                    </form>
                </div>
            @endcan
        </div>

        <div class="card">
            <div class="card-header">替代关系</div>
            <ul class="list-group list-group-flush">
                @forelse ($alternateGroups as $group)
                    <li class="list-group-item small">
                        <div class="fw-semibold">{{ $group->title }}</div>
                        <div class="text-muted">{{ $group->header->bom_code ?? '-' }}</div>
                        <div class="mt-1">
                            @foreach ($group->items as $item)
                                <span class="badge bg-light text-dark me-1">{{ $item->material->material_code ?? $item->mpn }} · {{ $item->levelLabel() }}</span>
                            @endforeach
                        </div>
                    </li>
                @empty
                    <li class="list-group-item text-muted small">没有替代关系。</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
