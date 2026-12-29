@extends('erp::layouts.admin')

@section('title', 'BOM 分类目录')

@section('content')
<div class="row g-3">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">分类目录（6 大类 / 中类 / 小类）</div>
            <div class="card-body">
                @foreach ($catalog as [$majorCode, $majorName, $mids])
                    <div class="mb-3">
                        <div class="fw-semibold">{{ $majorName }} <span class="text-muted small font-monospace">{{ $majorCode }}</span>
                            <span class="badge bg-light text-muted">{{ count($mids) }} 个中类</span>
                            <span class="badge bg-light text-muted">{{ collect($mids)->sum(fn ($mid) => count($mid[2])) }} 个小类</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered mb-0">
                                <tbody>
                                    @foreach ($mids as [$midCode, $midName, $smalls])
                                        <tr>
                                            <td style="width: 200px" class="small">{{ $midName }} <span class="text-muted font-monospace">{{ $midCode }}</span></td>
                                            <td class="small text-muted">
                                                @forelse ($smalls as [$smallCode, $smallName])
                                                    <span class="me-2">{{ $smallName }}<span class="text-muted font-monospace">({{ $smallCode }})</span></span>
                                                @empty
                                                    -
                                                @endforelse
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-header">新增自定义分类</div>
            <div class="card-body">
                <form method="POST" action="{{ route('erp.bom.admin.categories.store') }}">
                    @csrf
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small">大类</label>
                            <select name="major_code" class="form-select form-select-sm" required>
                                @foreach ($majors as $code => $name)
                                    <option value="{{ $code }}">{{ $name }}（{{ $code }}）</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small">大类名称</label>
                            <input name="major_name" class="form-control form-control-sm" required maxlength="32">
                        </div>
                        <div class="col-6"><label class="form-label small">中类码</label><input name="mid_code" class="form-control form-control-sm" maxlength="8"></div>
                        <div class="col-6"><label class="form-label small">中类名</label><input name="mid_name" class="form-control form-control-sm" maxlength="64"></div>
                        <div class="col-6"><label class="form-label small">小类码</label><input name="small_code" class="form-control form-control-sm" maxlength="8"></div>
                        <div class="col-6"><label class="form-label small">小类名</label><input name="small_name" class="form-control form-control-sm" maxlength="64"></div>
                    </div>
                    <button class="btn btn-primary btn-sm w-100 mt-2">新增</button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">自定义节点（{{ $custom->count() }}）</div>
            <ul class="list-group list-group-flush">
                @forelse ($custom as $node)
                    <li class="list-group-item d-flex justify-content-between align-items-center small">
                        <span>
                            {{ $node->path }} · {{ $node->small_name ?: ($node->mid_name ?: $node->major_name) }}
                        </span>
                        <form method="POST" action="{{ route('erp.bom.admin.categories.destroy', $node) }}">@csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
                        </form>
                    </li>
                @empty
                    <li class="list-group-item small text-muted">还没有自定义分类。</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
