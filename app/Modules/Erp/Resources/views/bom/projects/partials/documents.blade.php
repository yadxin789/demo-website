@php use App\Modules\Erp\Models\Bom\BomDocument; @endphp

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header">工程文档（{{ $documents->count() }} 份）</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th>标题</th><th>类型</th><th>版本</th><th>密级</th><th>大小</th><th>上传</th><th>操作</th></tr></thead>
                    <tbody>
                        @forelse ($documents as $document)
                            <tr>
                                <td class="small">{{ $document->title }}
                                    <div class="text-muted">{{ $document->original_name }}</div>
                                </td>
                                <td class="small">{{ $document->categoryLabel() }}</td>
                                <td class="small">{{ $document->doc_version ?? '-' }}</td>
                                <td class="small">
                                    <span class="badge bg-{{ $document->confidentiality === 'normal' ? 'light text-muted' : 'warning text-dark' }}">{{ $document->confidentialityLabel() }}</span>
                                </td>
                                <td class="small">{{ $document->sizeLabel() }}</td>
                                <td class="small text-muted">{{ $document->uploader->name ?? '-' }}<br>{{ $document->created_at?->format('Y-m-d') }}</td>
                                <td class="small text-nowrap">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('erp.bom.documents.download', $document) }}"><i class="fa-solid fa-download"></i></a>
                                    @can('bom.edit')
                                        <form method="POST" action="{{ route('erp.bom.documents.void', $document) }}" class="d-inline" onsubmit="return confirm('作废该文档？')">@csrf
                                            <button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-ban"></i></button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">工程还没有归档文档。</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header">上传文档</div>
            <div class="card-body">
                @can('bom.edit')
                    <form method="POST" action="{{ route('erp.bom.documents.store') }}" enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" name="bom_header_id" value="{{ $bom->id }}">
                        <div class="mb-2">
                            <label class="form-label small">标题 <span class="text-danger">*</span></label>
                            <input name="title" class="form-control form-control-sm" required maxlength="191" placeholder="例如：主板原理图 V1.2">
                        </div>
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label small">类型</label>
                                <select name="category" class="form-select form-select-sm">
                                    @foreach (BomDocument::CATEGORIES as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small">版本</label>
                                <input name="doc_version" class="form-control form-control-sm" maxlength="32" placeholder="V1.0">
                            </div>
                            <div class="col-12">
                                <label class="form-label small">密级</label>
                                <select name="confidentiality" class="form-select form-select-sm">
                                    @foreach (BomDocument::CONFIDENTIALITY as $value => $label)
                                        <option value="{{ $value }}" @selected($value === 'normal')>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label small">文件 <span class="text-danger">*</span></label>
                                <input type="file" name="file" class="form-control form-control-sm" required>
                                <div class="form-text">单个文件大小上限按设置项"文档大小上限"。</div>
                            </div>
                        </div>
                        <button class="btn btn-primary btn-sm mt-2 w-100">上传归档</button>
                    </form>
                @else
                    <p class="text-muted small mb-0">当前账号没有上传权限。</p>
                @endcan
            </div>
        </div>
    </div>
</div>
