@php use App\Modules\Erp\Models\Bom\BomAlternateItem; @endphp

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header">替代料组（{{ $alternateGroups->count() }} 组）</div>
            <div class="card-body">
                @forelse ($alternateGroups as $group)
                    <div class="border rounded p-2 mb-3">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="fw-semibold">{{ $group->title ?: ($group->material->name ?? '替代组') }}</div>
                                <div class="small text-muted font-monospace">{{ $group->material->material_code ?? '' }} · {{ $group->note ?: '无备注' }}</div>
                            </div>
                            @can('bom.edit')
                                @if ($bom->isEditable())
                                    <form method="POST" action="{{ route('erp.bom.alternates.destroy', $group) }}" onsubmit="return confirm('删除整组替代料？')">@csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                @endif
                            @endcan
                        </div>
                        <table class="table table-sm mb-2 mt-2">
                            <thead class="table-light"><tr><th style="width:60px">优先</th><th>物料 / 型号</th><th>等级</th><th>适用条件</th><th>评审记录</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($group->items as $item)
                                    <tr>
                                        <td class="small">{{ $item->priority }}</td>
                                        <td class="small">
                                            @if ($item->material)
                                                <a href="{{ route('erp.bom.materials.show', $item->material) }}" class="text-decoration-none">{{ $item->material->material_code }}</a>
                                                {{ $item->material->name }}
                                            @else
                                                {{ $item->mpn }}
                                            @endif
                                            @if ($item->is_primary)<span class="badge bg-primary-subtle text-primary-emphasis">主料</span>@endif
                                        </td>
                                        <td class="small">
                                            <span class="badge bg-{{ $item->level === BomAlternateItem::LEVEL_FULL ? 'success' : 'warning text-dark' }}">{{ $item->levelLabel() }}</span>
                                        </td>
                                        <td class="small">{{ $item->condition ?: ($item->level === BomAlternateItem::LEVEL_LIMITED ? '缺失' : '-') }}</td>
                                        <td class="small text-muted">{{ $item->review_note ?: '-' }}</td>
                                        <td class="text-end">
                                            @can('bom.edit')
                                                @if ($bom->isEditable() && ! $item->is_primary)
                                                    <form method="POST" action="{{ route('erp.bom.alternate-items.destroy', $item) }}">@csrf @method('DELETE')
                                                        <button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-xmark"></i></button>
                                                    </form>
                                                @endif
                                            @endcan
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @can('bom.edit')
                            @if ($bom->isEditable())
                                <form class="row g-2" method="POST" action="{{ route('erp.bom.alternates.items.store', $group) }}">
                                    @csrf
                                    <div class="col-md-3">
                                        <input name="mpn" class="form-control form-control-sm" placeholder="外部型号 / MPN">
                                    </div>
                                    <div class="col-md-2">
                                        <select name="level" class="form-select form-select-sm">
                                            @foreach (BomAlternateItem::LEVELS as $value => $label)
                                                <option value="{{ $value }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <input name="condition" class="form-control form-control-sm" placeholder="适用条件（有限替代必填）">
                                    </div>
                                    <div class="col-md-2">
                                        <input name="priority" type="number" min="1" class="form-control form-control-sm" placeholder="优先级">
                                    </div>
                                    <div class="col-md-1">
                                        <button class="btn btn-outline-primary btn-sm w-100">加</button>
                                    </div>
                                </form>
                            @endif
                        @endcan
                    </div>
                @empty
                    <p class="text-muted small mb-0">还没有替代料组。</p>
                @endforelse
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header">新建替代组</div>
            <div class="card-body">
                @can('bom.edit')
                    @if ($bom->isEditable())
                        <form method="POST" action="{{ route('erp.bom.alternates.store', $bom) }}">
                            @csrf
                            <div class="mb-2">
                                <label class="form-label small">主物料 <span class="text-danger">*</span></label>
                                <select name="material_id" class="form-select form-select-sm" required>
                                    <option value="">请选择本工程中的物料</option>
                                    @foreach ($bom->lines as $line)
                                        @if ($line->material)
                                            <option value="{{ $line->material->id }}">#{{ $line->line_no }} {{ $line->material->material_code }} · {{ $line->material->name }}</option>
                                        @endif
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small">组名称</label>
                                <input name="title" class="form-control form-control-sm" maxlength="128" placeholder="默认取物料名 + 替代组">
                            </div>
                            <div class="mb-2">
                                <label class="form-label small">备注</label>
                                <input name="note" class="form-control form-control-sm" maxlength="255">
                            </div>
                            <button class="btn btn-primary btn-sm w-100">创建替代组</button>
                        </form>
                    @else
                        <p class="text-muted small mb-0">工程已只读，替代料变更请走 ECN。</p>
                    @endif
                @endcan
            </div>
        </div>
    </div>
</div>
