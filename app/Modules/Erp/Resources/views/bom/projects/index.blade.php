@extends('erp::layouts.admin')

@section('title', 'BOM 工程')

@section('content')
<div class="card mb-3">
    <div class="card-body d-flex flex-wrap gap-3 justify-content-between align-items-center">
        <div class="d-flex gap-4">
            <div><div class="text-muted small">工程总数</div><div class="fs-4 fw-semibold">{{ $summary['total'] }}</div></div>
            <div><div class="text-muted small">草稿</div><div class="fs-4 fw-semibold">{{ $summary['draft'] }}</div></div>
            <div><div class="text-muted small">评审中</div><div class="fs-4 fw-semibold">{{ $summary['review'] }}</div></div>
            <div><div class="text-muted small">已发布</div><div class="fs-4 fw-semibold">{{ $summary['released'] }}</div></div>
            <div><div class="text-muted small">条目总数</div><div class="fs-4 fw-semibold">{{ $summary['lines'] }}</div></div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('erp.bom.workbench') }}" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-gauge me-1"></i>BOM 工作台</a>
            @can('bom.create')
                <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createBom"><i class="fa-solid fa-plus me-1"></i>新建工程</button>
            @endcan
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">工程列表（共 {{ $boms->total() }} 条）</div>
    <div class="card-body">
        <form class="row g-2 mb-3" method="GET">
            <div class="col-md-4">
                <input type="text" name="keyword" class="form-control form-control-sm" placeholder="工程编码 / 名称" value="{{ request('keyword') }}">
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select form-select-sm">
                    <option value="">全部状态</option>
                    @foreach (['draft' => '草稿', 'review' => '评审中', 'approved' => '已发布', 'archived' => '已归档', 'obsolete' => '已作废'] as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-outline-secondary btn-sm w-100">查询</button></div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr><th>工程编码</th><th>产品</th><th>版本</th><th>状态</th><th>条目</th><th>目标产量</th><th>负责人</th><th>校验</th><th>更新</th><th>操作</th></tr>
                </thead>
                <tbody>
                    @forelse ($boms as $bom)
                        <tr>
                            <td>
                                <a href="{{ route('erp.bom.projects.show', $bom) }}" class="text-decoration-none font-monospace">{{ $bom->bom_code }}</a>
                                <div class="small text-muted">{{ $bom->name ?: '-' }}</div>
                            </td>
                            <td class="small">
                                {{ $bom->product->material_code ?? '-' }}
                                <div class="text-muted">{{ $bom->product->name ?? '' }}</div>
                            </td>
                            <td>{{ $bom->version }}</td>
                            <td><span class="badge bg-{{ $bom->statusBadge() }}">{{ $bom->statusLabel() }}</span></td>
                            <td>{{ $bom->lines_count }}</td>
                            <td>{{ rtrim(rtrim(number_format((float) $bom->target_qty, 4, '.', ''), '0'), '.') }}</td>
                            <td class="small">{{ $bom->owner->name ?? '-' }}</td>
                            <td class="small">
                                @if ($bom->validated_at)
                                    <span class="text-success"><i class="fa-solid fa-check"></i> {{ $bom->validated_at->format('m-d H:i') }}</span>
                                @else
                                    <span class="text-muted">未校验</span>
                                @endif
                            </td>
                            <td class="small text-muted">{{ $bom->updated_at?->format('Y-m-d H:i') }}</td>
                            <td>
                                <a href="{{ route('erp.bom.projects.show', $bom) }}" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-table-list"></i></a>
                                <a href="{{ route('erp.bom.compare', $bom) }}" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-code-compare"></i></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="text-center text-muted py-4">暂无 BOM 工程，先新建一个工程。</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $boms->links() }}
    </div>
</div>

@can('bom.create')
<div class="modal fade" id="createBom" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" method="POST" action="{{ route('erp.bom.projects.store') }}">
            @csrf
            <div class="modal-header"><h5 class="modal-title">新建 BOM 工程</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">产品物料 <span class="text-danger">*</span></label>
                    <select name="product_material_id" class="form-select" required>
                        <option value="">请选择</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}">{{ $product->material_code }} · {{ $product->name }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">只能从已启用的物料主数据里选产品。</div>
                </div>
                <div class="row g-2">
                    <div class="col-8"><label class="form-label">工程名称</label><input name="name" class="form-control" maxlength="128" placeholder="默认取产品名 + BOM"></div>
                    <div class="col-4"><label class="form-label">版本</label><input name="version" class="form-control" value="V1.0"></div>
                    <div class="col-6"><label class="form-label">目标产量</label><input name="target_qty" type="number" step="0.0001" min="0.0001" value="1" class="form-control"></div>
                    <div class="col-6"><label class="form-label">备注</label><input name="remark" class="form-control" maxlength="500"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">取消</button>
                <button class="btn btn-primary">创建</button>
            </div>
        </form>
    </div>
</div>
@endcan
@endsection
