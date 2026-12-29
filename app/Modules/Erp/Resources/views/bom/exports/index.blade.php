@extends('erp::layouts.admin')

@section('title', 'BOM 导出中心')

@section('content')
<div class="card mb-3">
    <div class="card-header">导出中心</div>
    <div class="card-body">
        <form class="row g-2 align-items-end" method="GET">
            <div class="col-md-5">
                <label class="form-label small">选择 BOM 工程</label>
                <select name="bom" class="form-select form-select-sm" onchange="this.form.submit()">
                    @foreach ($boms as $bom)
                        <option value="{{ $bom->id }}" @selected($current && $current->id === $bom->id)>{{ $bom->bom_code }} · v{{ $bom->version }} · {{ $bom->name }}</option>
                    @endforeach
                </select>
            </div>
        </form>
    </div>
</div>

@if ($current)
    <div class="card">
        <div class="card-header">{{ $current->bom_code }} · v{{ $current->version }} · 六套模板</div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light"><tr><th>模板</th><th>说明</th><th style="width:220px">下载</th></tr></thead>
                <tbody>
                    @foreach ($types as $key => $type)
                        <tr>
                            <td class="fw-semibold small">{{ $type['label'] }}</td>
                            <td class="small text-muted">{{ $type['description'] }}</td>
                            <td>
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('erp.bom.exports.download', ['bom' => $current, 'type' => $key, 'format' => 'xlsx']) }}">
                                    <i class="fa-solid fa-file-excel me-1"></i>Excel
                                </a>
                                <a class="btn btn-sm btn-outline-secondary" href="{{ route('erp.bom.exports.download', ['bom' => $current, 'type' => $key, 'format' => 'csv']) }}">
                                    <i class="fa-solid fa-file-csv me-1"></i>CSV
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-footer small text-muted">
            导出内容按工程"目标产量"计算需求量；缺价行在成本表里标注为"缺价"，不会被当成 0。
            标签打印：<a href="{{ route('erp.bom.labels', $current) }}" target="_blank">打开打印视图</a>
        </div>
    </div>
@else
    <div class="alert alert-info">还没有 BOM 工程可导出。</div>
@endif
@endsection
