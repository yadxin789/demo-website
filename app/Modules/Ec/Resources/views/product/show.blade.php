@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h1 class="mb-0">商品详情：{{ $product->name }}</h1>
    <div class="d-inline-flex gap-2">
        <a href="{{ route('ec.product.listings', $product->id) }}" class="btn btn-outline-primary btn-sm">平台映射 / 上架</a>
        <a href="{{ route('ec.product.sku.create', $product->id) }}" class="btn btn-outline-primary btn-sm">新增 SKU</a>
        <a href="{{ route('ec.product.edit', $product->id) }}" class="btn btn-outline-secondary btn-sm">编辑主数据</a>
        <a href="{{ route('ec.product.index') }}" class="btn btn-outline-secondary btn-sm">返回列表</a>
    </div>
</div>

<div class="row g-3 mt-1">
    <div class="col-lg-4">
        <div class="card ec-card">
            <div class="card-header">基础信息</div>
            <div class="card-body">
                <div class="ec-detail-row"><div class="ec-detail-label">SPU 编码</div><div class="ec-detail-value">{{ $product->code }}</div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">品牌</div><div class="ec-detail-value">{{ $product->brand_name ?: '—' }}</div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">分类</div><div class="ec-detail-value">{{ $product->category_name ?: '—' }}</div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">状态</div><div class="ec-detail-value">{{ $product->status }}</div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">单位 / 重量</div><div class="ec-detail-value">{{ $product->unit ?: '—' }} / {{ $product->weight ?: 0 }}</div></div>
                <div class="ec-detail-row"><div class="ec-detail-label">描述</div><div class="ec-detail-value">{{ $product->description ?: '—' }}</div></div>
            </div>
        </div>
        <div class="card ec-card mt-3">
            <div class="card-header">商品图片</div>
            <div class="card-body">
                <form method="POST" action="{{ route('ec.product.images.store', $product->id) }}" enctype="multipart/form-data" class="d-flex gap-2 align-items-center mb-3">
                    @csrf
                    <input type="file" class="form-control form-control-sm" name="images[]" multiple accept="image/*">
                    <button class="btn btn-primary btn-sm" type="submit">上传图片</button>
                </form>
                <div class="d-flex flex-wrap">
                    @forelse ($images as $image)
                        <div class="border rounded p-2 me-2 mb-2 text-center" style="max-width:120px">
                    @php $imgSrc = Str::startsWith($image->path, 'assets/') ? asset($image->path) : asset('storage/' . $image->path); @endphp
                            <img src="{{ $imgSrc }}" alt="" style="max-height:72px" class="d-block mx-auto mb-1">
                            @if ($image->is_main)
                                <span class="badge bg-primary mb-1">主图</span>
                            @endif
                            <div class="d-flex gap-1 justify-content-center">
                                @if (! $image->is_main)
                                    <form method="POST" action="{{ route('ec.product.image.main', [$product->id, $image->id]) }}">
                                        @csrf @method('PATCH')
                                        <button type="submit" class="btn btn-sm btn-outline-secondary py-0">设主图</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('ec.product.image.destroy', [$product->id, $image->id]) }}" onsubmit="return confirm('确认删除该图片？')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger py-0">删除</button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <span class="text-muted">暂无图片</span>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card ec-card">
            <div class="card-header">SKU 列表</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr>
                        <th>SKU 编码</th><th>规格</th><th>成本价</th><th>销售价</th><th>库存</th><th>状态</th><th class="text-end">操作</th>
                    </tr></thead>
                    <tbody>
                    @forelse ($skus as $sku)
                        <tr>
                            <td>{{ $sku->sku_code }}</td>
                            <td>{{ $sku->specs_label ?: '—' }}</td>
                            <td>{{ $sku->cost_price ?: '—' }}</td>
                            <td>{{ $sku->sale_price ?: '—' }}</td>
                            <td>{{ $sku->stock_qty }}</td>
                            <td>{{ $sku->status }}</td>
                            <td class="text-end">
                                <a class="btn btn-sm btn-outline-secondary" href="{{ route('ec.product.sku.edit', [$product->id, $sku->id]) }}">编辑</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-5">暂无 SKU，请先新增</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
