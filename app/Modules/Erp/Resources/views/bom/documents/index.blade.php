@extends('erp::layouts.admin')

@section('title', 'BOM 文档中心')

@section('content')
@php use App\Modules\Erp\Models\Bom\BomDocument; @endphp

<div class="card">
    <div class="card-header">文档中心（共 {{ $documents->total() }} 份，单文件上限 {{ $maxMb }} MB）</div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-lg-8">
                <form class="row g-2 mb-3" method="GET">
                    <div class="col-md-3">
                        <select name="category" class="form-select form-select-sm">
                            <option value="">全部类型</option>
                            @foreach ($categories as $value => $label)
                                <option value="{{ $value }}" @selected(request('category') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4"><input name="keyword" class="form-control form-control-sm" placeholder="文档标题" value="{{ request('keyword') }}"></div>
                    <div class="col-md-2"><button class="btn btn-outline-secondary btn-sm w-100">筛选</button></div>
                </form>

                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light"><tr><th>标题</th><th>类型</th><th>工程</th><th>密级</th><th>大小</th><th>上传</th><th>操作</th></tr></thead>
                        <tbody>
                            @forelse ($documents as $document)
                                <tr>
                                    <td class="small">{{ $document->title }}
                                        <div class="text-muted">{{ $document->original_name }}</div>
                                    </td>
                                    <td class="small">{{ $document->categoryLabel() }}</td>
                                    <td class="small">
                                        @if ($document->header)
                                            <a class="text-decoration-none" href="{{ route('erp.bom.projects.show', ['bom' => $document->header, 'tab' => 'documents']) }}">{{ $document->header->bom_code }}</a>
                                        @else - @endif
                                    </td>
                                    <td class="small">{{ $document->confidentialityLabel() }}</td>
                                    <td class="small">{{ $document->sizeLabel() }}</td>
                                    <td class="small text-muted">{{ $document->uploader->name ?? '-' }}<br>{{ $document->created_at?->format('Y-m-d') }}</td>
                                    <td class="small text-nowrap">
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('erp.bom.documents.download', $document) }}"><i class="fa-solid fa-download"></i></a>
                                        @can('bom.edit')
                                            <form action="{{ route('erp.bom.documents.void', $document) }}" method="POST" class="d-inline" onsubmit="return confirm('作废该文档？')">@csrf
                                                <button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-ban"></i></button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted py-4">还没有归档文档。</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $documents->links() }}
            </div>

            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header">上传归档</div>
                    <div class="card-body">
                        @can('bom.edit')
                            <form method="POST" action="{{ route('erp.bom.documents.store') }}" enctype="multipart/form-data">
                                @csrf
                                <div class="mb-2">
                                    <label class="form-label small">归属工程</label>
                                    <select name="bom_header_id" class="form-select form-select-sm">
                                        <option value="">不关联工程（物料级文档）</option>
                                        @foreach ($boms as $bom)
                                            <option value="{{ $bom->id }}">{{ $bom->bom_code }} · {{ $bom->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small">标题 <span class="text-danger">*</span></label>
                                    <input name="title" class="form-control form-control-sm" required maxlength="191">
                                </div>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <label class="form-label small">类型</label>
                                        <select name="category" class="form-select form-select-sm">
                                            @foreach ($categories as $value => $label)
                                                <option value="{{ $value }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small">版本</label>
                                        <input name="doc_version" class="form-control form-control-sm" maxlength="32">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label small">密级</label>
                                        <select name="confidentiality" class="form-select form-select-sm">
                                            @foreach (BomDocument::CONFIDENTIALITY as $value => $label)
                                                <option value="{{ $value }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label small">文件 <span class="text-danger">*</span></label>
                                        <input type="file" name="file" class="form-control form-control-sm" required>
                                    </div>
                                </div>
                                <button class="btn btn-primary btn-sm w-100 mt-2">上传</button>
                            </form>
                        @else
                            <p class="text-muted small mb-0">当前账号没有上传权限。</p>
                        @endcan
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
