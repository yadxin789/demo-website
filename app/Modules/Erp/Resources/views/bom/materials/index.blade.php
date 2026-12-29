@extends('erp::layouts.admin')

@section('title', 'BOM 物料库')

@section('content')
<div class="card">
    <div class="card-header">物料库（按六类筛选，共 {{ $materials->total() }} 条）</div>
    <div class="card-body">
        <form class="row g-2 mb-3" method="GET">
            <div class="col-md-3">
                <select name="major" class="form-select form-select-sm">
                    <option value="">全部大类</option>
                    @foreach ($majors as $code => $name)
                        <option value="{{ $code }}" @selected(request('major') === $code)>{{ $name }}（{{ $code }}）</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <input name="keyword" class="form-control form-control-sm" placeholder="料号 / 名称 / 规格" value="{{ request('keyword') }}">
            </div>
            <div class="col-md-2"><button class="btn btn-outline-secondary btn-sm w-100">查询</button></div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-light"><tr><th>料号</th><th>名称/规格</th><th>大类</th><th>单位</th><th>阶梯价档</th><th>最低价</th><th>被引用</th><th>MPN</th><th>操作</th></tr></thead>
                <tbody>
                    @forelse ($materials as $material)
                        @php
                            $use = $usage[$material->id] ?? null;
                            $tier = $tiers[$material->id] ?? null;
                        @endphp
                        <tr>
                            <td class="font-monospace small">
                                <a href="{{ route('erp.bom.materials.show', $material) }}" class="text-decoration-none">{{ $material->material_code }}</a>
                            </td>
                            <td class="small">
                                {{ $material->name }}
                                <div class="text-muted">{{ \Illuminate\Support\Str::limit((string) $material->spec, 40) }}</div>
                            </td>
                            <td class="small">{{ $material->category->name ?? $material->category_code ?? '-' }}</td>
                            <td class="small">{{ $material->unit }}</td>
                            <td class="small">{{ $tier->total ?? 0 }}</td>
                            <td class="small">{{ $tier ? number_format((float) $tier->min_price, 4) : '—' }}</td>
                            <td class="small">{{ $use->total ?? 0 }} 行</td>
                            <td class="small">{{ $material->mpns_count }}</td>
                            <td><a class="btn btn-sm btn-outline-primary" href="{{ route('erp.bom.materials.show', $material) }}">详情</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-muted py-4">没有匹配的物料。</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $materials->links() }}
    </div>
</div>
@endsection
