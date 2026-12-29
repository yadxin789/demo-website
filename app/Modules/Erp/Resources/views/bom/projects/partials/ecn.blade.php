@php use App\Modules\Erp\Models\Bom\BomEcnRecord; @endphp

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>变更单（{{ $ecns->count() }} 条）</span>
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('erp.bom.ecns.index', ['bom' => $bom->id]) }}">变更中心</a>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th>ECN</th><th>类型</th><th>状态</th><th>影响版本</th><th>生效方式</th><th>操作</th></tr></thead>
                    <tbody>
                        @forelse ($ecns as $ecn)
                            <tr>
                                <td class="small">
                                    <a href="{{ route('erp.bom.ecns.show', $ecn) }}" class="text-decoration-none font-monospace">{{ $ecn->code }}</a>
                                    <div class="text-muted">{{ \Illuminate\Support\Str::limit($ecn->content, 30) }}</div>
                                </td>
                                <td class="small">{{ $ecn->typeLabel() }}</td>
                                <td><span class="badge bg-{{ $ecn->statusBadge() }}">{{ $ecn->statusLabel() }}</span></td>
                                <td class="small">{{ $ecn->affected_version ?? '-' }}</td>
                                <td class="small">{{ $ecn->modeLabel() }}{{ $ecn->effective_date ? ' · ' . $ecn->effective_date->format('Y-m-d') : '' }}</td>
                                <td class="small">
                                    @can('bom.approve')
                                        @if ($ecn->status === BomEcnRecord::PENDING)
                                            <form method="POST" action="{{ route('erp.bom.ecns.transition', $ecn) }}" class="d-inline">@csrf
                                                <input type="hidden" name="to" value="approved">
                                                <button class="btn btn-sm btn-outline-success">批准</button>
                                            </form>
                                        @elseif ($ecn->status === BomEcnRecord::APPROVED)
                                            <form method="POST" action="{{ route('erp.bom.ecns.transition', $ecn) }}" class="d-inline">@csrf
                                                <input type="hidden" name="to" value="effective">
                                                <button class="btn btn-sm btn-primary">生效并升版</button>
                                            </form>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">还没有变更单。</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header">提交变更（ECN）</div>
            <div class="card-body">
                @can('bom.edit')
                    <form method="POST" action="{{ route('erp.bom.ecns.store', $bom) }}">
                        @csrf
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label small">变更类型</label>
                                <select name="change_type" class="form-select form-select-sm">
                                    @foreach (BomEcnRecord::TYPES as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small">生效方式</label>
                                <select name="effective_mode" class="form-select form-select-sm">
                                    @foreach (BomEcnRecord::MODES as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label small">变更内容 <span class="text-danger">*</span></label>
                                <textarea name="content" class="form-control form-control-sm" rows="3" required maxlength="2000" placeholder="例如：U3 由 MP2482 改为 TPS5430，位号不变"></textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label small">变更原因</label>
                                <input name="reason" class="form-control form-control-sm" maxlength="1000" placeholder="例如：原型号停产">
                            </div>
                            <div class="col-6">
                                <label class="form-label small">生效日期</label>
                                <input type="date" name="effective_date" class="form-control form-control-sm">
                            </div>
                            <div class="col-6">
                                <label class="form-label small">批次号</label>
                                <input name="batch_no" class="form-control form-control-sm" maxlength="64">
                            </div>
                            <div class="col-12">
                                <label class="form-label small">影响评估 / 旧料处置</label>
                                <textarea name="impact" class="form-control form-control-sm" rows="2" maxlength="1000"></textarea>
                            </div>
                            <div class="col-12 d-flex gap-2">
                                <button class="btn btn-primary btn-sm" name="submit" value="1">提交审批</button>
                                <button class="btn btn-outline-secondary btn-sm">存为草稿</button>
                            </div>
                        </div>
                    </form>
                @else
                    <p class="text-muted small mb-0">当前账号没有 BOM 编辑权限。</p>
                @endcan
            </div>
        </div>
    </div>
</div>
