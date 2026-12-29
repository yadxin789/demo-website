@php
    use App\Modules\Erp\Support\BomCatalog;

    $categoryLabel = BomCatalog::label($tab);
    $editable = $bom->isEditable();
    $money = fn ($value) => $value === null ? '—' : number_format((float) $value, 2);
    $writable = collect($fields)->filter(fn ($f) => ($f['source'] ?? '') !== 'material' && ($f['editable'] ?? false) && $f['key'] !== 'line_no');
@endphp

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>{{ $categoryLabel }}（{{ $visible->count() }} 行）<span class="text-muted small ms-2">{{ BomCatalog::fields()[$tab]['description'] ?? '' }}</span></span>
        <div class="d-flex gap-2">
            @can('bom.edit')
                @if ($editable)
                    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#bomItemModal"><i class="fa-solid fa-plus me-1"></i>新增条目</button>
                @endif
            @endcan
            <a class="btn btn-outline-secondary btn-sm" href="{{ route('erp.bom.projects.show', ['bom' => $bom, 'tab' => 'cost']) }}">成本视图</a>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        @foreach ($fields as $field)
                            <th class="small text-nowrap">{{ $field['label'] }}</th>
                        @endforeach
                        <th class="small">金额</th>
                        <th class="small text-end">操作</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($visible as $line)
                        @php
                            $values = ['id' => $line->id, 'line_no' => $line->line_no];
                            foreach ($writable as $field) {
                                $values[$field['key']] = in_array($field['key'], ['quantity'], true)
                                    ? (float) $line->qty_per
                                    : $line->columnValue($field['key'], (float) $bom->target_qty);
                            }
                            $values['designator'] = $line->designatorText();
                            $cost = $costLines[$line->id] ?? null;
                        @endphp
                        <tr>
                            @foreach ($fields as $field)
                                @php $key = $field['key']; @endphp
                                <td class="small text-nowrap">
                                    @switch($key)
                                        @case('line_no')
                                            <span class="text-muted">{{ $line->line_no }}</span>
                                            @break
                                        @case('designator')
                                            <span class="font-monospace">{{ \Illuminate\Support\Str::limit($line->designatorText(), 40) ?: '-' }}</span>
                                            @break
                                        @case('part_number')
                                            @if ($line->material)
                                                <a href="{{ route('erp.bom.materials.show', $line->material) }}" class="text-decoration-none font-monospace">{{ $line->material->material_code }}</a>
                                            @else
                                                <span class="text-danger">待建料号</span>
                                            @endif
                                            @break
                                        @case('unit_price')
                                            {{ $money($line->unit_price) }}
                                            @break
                                        @case('quantity')
                                            {{ rtrim(rtrim(number_format((float) $line->qty_per, 4, '.', ''), '0'), '.') }}
                                            @break
                                        @case('mpn')
                                            {{ $line->material?->mpns->first()->mpn ?? ($line->attrs['mpn'] ?? '-') }}
                                            @break
                                        @case('manufacturer')
                                            {{ $line->material?->mpns->first()->manufacturer ?? ($line->attrs['manufacturer'] ?? '-') }}
                                            @break
                                        @case('supplier')
                                            {{ $line->material?->mpns->first()?->supplier?->name ?? '-' }}
                                            @break
                                        @case('spn')
                                            {{ $line->material?->mpns->first()?->spn ?? '-' }}
                                            @break
                                        @case('notes')
                                            <span title="{{ $line->notes }}">{{ \Illuminate\Support\Str::limit((string) $line->notes, 24) ?: '-' }}</span>
                                            @break
                                        @default
                                            {{ $line->columnValue($key, (float) $bom->target_qty) ?? '-' }}
                                    @endswitch
                                </td>
                            @endforeach
                            <td class="small text-nowrap">
                                @if ($cost && ! $cost['missing'])
                                    {{ number_format((float) $cost['amount'], 2) }}
                                @else
                                    <span class="text-danger">缺价</span>
                                @endif
                                @if ($line->is_critical) <span class="badge bg-danger-subtle text-danger-emphasis ms-1">关键</span> @endif
                                @foreach ($line->flags ?? [] as $flag)
                                    <span class="badge bg-light text-muted">{{ \App\Modules\Erp\Models\Bom\BomLine::FLAGS[$flag] ?? $flag }}</span>
                                @endforeach
                            </td>
                            <td class="text-end text-nowrap">
                                @can('bom.edit')
                                    @if ($editable)
                                        <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#bomItemModal" data-values="{{ json_encode($values) }}"><i class="fa-solid fa-pen"></i></button>
                                        <form method="POST" action="{{ route('erp.bom.items.destroy', $line) }}" class="d-inline" onsubmit="return confirm('删除第 {{ $line->line_no }} 行？行号会自动重排。')">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
                                        </form>
                                    @else
                                        <span class="text-muted small">只读</span>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($fields) + 2 }}" class="text-center text-muted py-4">该子表还没有条目。</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@can('bom.edit')
@if ($editable)
<div class="modal fade" id="bomItemModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" method="POST" action="{{ route('erp.bom.items.store', $bom) }}" id="bomItemForm">
            @csrf
            <input type="hidden" name="_method" value="POST" id="bomItemMethod">
            <input type="hidden" name="category" value="{{ $tab }}">
            <input type="hidden" name="material_id" value="">
            <div class="modal-header">
                <h5 class="modal-title" id="bomItemModalTitle">新增{{ $categoryLabel }}条目</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2">
                    <div class="col-md-7">
                        <label class="form-label small">物料（按编码/名称搜索）</label>
                        <input class="form-control form-control-sm" name="material_search" list="materialOptions" placeholder="输入料号或名称，从下拉选择">
                        <datalist id="materialOptions"></datalist>
                        <div class="form-text">不选物料也可以先记录描述，电子料校验时会要求补料号。</div>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small">分类（自动归类，可改）</label>
                        <select class="form-select form-select-sm" name="subcategory">
                            <option value="">按名称自动归类</option>
                            @foreach ($subcategoryOptions as $path => $label)
                                <option value="{{ $path }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    @foreach ($writable as $field)
                        @php $key = $field['key']; @endphp
                        <div class="col-md-4">
                            <label class="form-label small">{{ $field['label'] }}</label>
                            @if (($field['type'] ?? 'text') === 'select')
                                <select class="form-select form-select-sm" name="{{ $key }}">
                                    <option value="">-</option>
                                    @foreach (($field['options'] ?? []) as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input class="form-control form-control-sm" name="{{ $key }}" type="{{ in_array(($field['type'] ?? 'text'), ['number','int'], true) ? 'number' : 'text' }}"
                                       @if (($field['type'] ?? '') === 'number') step="0.0001" @endif
                                       @if (($field['type'] ?? '') === 'int') step="1" @endif>
                            @endif
                        </div>
                    @endforeach
                    <div class="col-md-4">
                        <label class="form-label small">损耗率 %</label>
                        <input class="form-control form-control-sm" name="loss_rate" type="number" step="0.01" min="0" value="0">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">准备量</label>
                        <input class="form-control form-control-sm" name="setup_quantity" type="number" step="0.0001" min="0" value="0">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">取整倍数</label>
                        <input class="form-control form-control-sm" name="rounding_multiple" type="number" step="0.0001" min="0.0001" value="1">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">裁切件数</label>
                        <input class="form-control form-control-sm" name="piece_count" type="number" step="0.0001" min="0">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">父条目（做层级用）</label>
                        <select class="form-select form-select-sm" name="parent_id">
                            <option value="">顶级</option>
                            @foreach ($visible as $candidate)
                                <option value="{{ $candidate->id }}">#{{ $candidate->line_no }} {{ $candidate->material->name ?? $candidate->value }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="checkbox" name="is_critical" value="1" id="isCritical">
                            <label class="form-check-label small" for="isCritical">关键件</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small">属性标记</label><br>
                        @foreach (\App\Modules\Erp\Models\Bom\BomLine::FLAGS as $flag => $label)
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="flags[]" value="{{ $flag }}" id="flag-{{ $flag }}">
                                <label class="form-check-label small" for="flag-{{ $flag }}">{{ $label }}</label>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">取消</button>
                <button class="btn btn-primary">保存</button>
            </div>
        </form>
    </div>
</div>
@endif
@endcan
