@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h1 class="mb-0">平台映射 / 上架记录：{{ $product->name }}</h1>
    <a href="{{ route('ec.product.show', $product->id) }}" class="btn btn-outline-secondary btn-sm">返回商品详情</a>
</div>

@if ($skus->isEmpty())
    <div class="alert alert-info mt-3">该商品还没有 SKU，请先在商品详情中新增 SKU。</div>
@else
<div class="card ec-card mt-3">
    <div class="card-header">建立店铺映射</div>
    <div class="card-body">
        <form method="POST" action="{{ route('ec.product.listing.store', $product->id) }}">
            @csrf
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">SKU</label>
                    <select class="form-select" name="sku_id" required>
                        @foreach ($skus as $sku)
                            <option value="{{ $sku->id }}">{{ $sku->sku_code }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">目标店铺</label>
                    <select class="form-select" name="shop_id" required>
                        @foreach ($shops as $shop)
                            <option value="{{ $shop->id }}">{{ $shop->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">平台 SKU 编码</label>
                    <input class="form-control" name="platform_sku" placeholder="留空则取内部 SKU">
                </div>
                <div class="col-md-6">
                    <label class="form-label">平台商品货号</label>
                    <input class="form-control" name="platform_product_no">
                </div>
                <div class="col-md-6">
                    <label class="form-label">平台商品链接</label>
                    <input class="form-control" name="platform_url" placeholder="https://...">
                </div>
            </div>
            <div class="mt-3">
                <button class="btn btn-primary btn-sm" type="submit">保存映射</button>
            </div>
        </form>
    </div>
</div>
@endif

<div class="card ec-card mt-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr>
                <th>店铺</th><th>内部 SKU</th><th>平台 SKU</th><th>货号</th><th>链接</th>
                <th>发布状态</th><th>同步状态</th><th>发布时间</th><th class="text-end">操作</th>
            </tr></thead>
            <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row->shop_name }}</td>
                    <td>{{ $row->sku_code }}</td>
                    <td>{{ $row->platform_sku ?: '—' }}</td>
                    <td>{{ $row->platform_product_no ?: '—' }}</td>
                    <td>
                        @if ($row->platform_url)
                            <a href="{{ $row->platform_url }}" target="_blank" rel="noopener">查看</a>
                        @else — @endif
                    </td>
                    <td>{{ $row->publish_status }}</td>
                    <td>{{ $row->sync_status }}</td>
                    <td>{{ $row->published_at ?: '—' }}</td>
                    <td class="text-end">
                        @if ($row->publish_status === 'listed')
                            <form method="POST" action="{{ route('ec.listing.publish', $row->id) }}" class="d-inline" onsubmit="return confirm('确认下架？')">
                                @csrf
                                <input type="hidden" name="action" value="offline">
                                <button class="btn btn-sm btn-outline-secondary" type="submit">下架</button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('ec.listing.publish', $row->id) }}" class="d-inline" onsubmit="return confirm('确认上架到店铺？')">
                                @csrf
                                <button class="btn btn-sm btn-outline-primary" type="submit">上架</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-center text-muted py-5">暂无映射记录</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
