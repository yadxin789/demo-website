@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head"><h1>批次与库位</h1></div>

<div class="card ec-card mt-3">
    <div class="card-header">库位列表</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>库位编码</th><th>仓库</th><th>通道</th><th>货架</th><th>层位</th><th>容量</th><th>状态</th></tr></thead>
            <tbody>
            @forelse ($locations as $row)
                <tr>
                    <td>{{ $row->code }}</td><td>{{ $row->warehouse_name }}</td>
                    <td>{{ $row->aisle ?: '—' }}</td><td>{{ $row->shelf ?: '—' }}</td><td>{{ $row->layer ?: '—' }}</td>
                    <td>{{ $row->capacity }}</td><td>{{ $row->status }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-5">暂无库位</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if (method_exists($locations, 'links'))<div class="card-footer bg-white border-top-0">{{ $locations->links() }}</div>@endif
</div>

<div class="card ec-card mt-3"><div class="card-body">
    <h6>新建库位</h6>
    <form method="POST" action="{{ route('ec.location.store') }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-md-2"><label class="form-label">库位编码</label><input class="form-control" name="code" required maxlength="64"></div>
        <div class="col-md-3">
            <label class="form-label">仓库</label>
            <select class="form-select" name="warehouse_id" required>
                @foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-2"><label class="form-label">通道</label><input class="form-control" name="aisle" maxlength="20"></div>
        <div class="col-md-2"><label class="form-label">货架</label><input class="form-control" name="shelf" maxlength="20"></div>
        <div class="col-md-1"><label class="form-label">层位</label><input class="form-control" name="layer" maxlength="20"></div>
        <div class="col-md-2"><label class="form-label">容量</label><input type="number" min="0" class="form-control" name="capacity" value="0"></div>
        <div class="col-md-12">
            <label class="form-label">状态</label>
            <select class="form-select" name="status"><option value="active">启用</option><option value="disabled">停用</option></select>
        </div>
        <div class="col-md-12"><button class="btn btn-primary" type="submit">保存库位</button></div>
    </form>
</div></div>

<div class="card ec-card mt-3">
    <div class="card-header">批次台账</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>批次号</th><th>SKU</th><th>仓库</th><th>库位</th><th>数量</th><th>生产日期</th><th>效期</th><th>锁定</th></tr></thead>
            <tbody>
            @forelse ($batches as $row)
                @php
                    $daysLeft = $row->expire_at ? now()->startOfDay()->diffInDays(\Illuminate\Support\Carbon::parse($row->expire_at), false) : null;
                    $expired = $daysLeft !== null && $daysLeft < 0;
                    $near = $daysLeft !== null && $daysLeft >= 0 && $daysLeft <= 30;
                @endphp
                <tr>
                    <td>{{ $row->batch_no }}</td><td>{{ $row->sku_code }}</td>
                    <td>{{ $row->warehouse_name }}</td><td>{{ $row->location_code ?: '—' }}</td>
                    <td>{{ $row->qty }}</td>
                    <td>{{ $row->produced_at ?: '—' }}</td>
                    <td>{{ $row->expire_at ?: '—' }}
                        @if ($expired)<span class="badge bg-danger ms-1">已过期</span>
                        @elseif ($near)<span class="badge bg-warning text-dark ms-1">临期 {{ $daysLeft }} 天</span>@endif
                    </td>
                    <td>{{ $row->locked ? '锁定' : '正常' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted py-5">暂无批次</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if (method_exists($batches, 'links'))<div class="card-footer bg-white border-top-0">{{ $batches->links() }}</div>@endif
</div>

<div class="card ec-card mt-3"><div class="card-body">
    <h6>登记批次</h6>
    <form method="POST" action="{{ route('ec.batch.store') }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-md-3">
            <label class="form-label">SKU</label>
            <select class="form-select" name="sku_id" required>
                @foreach ($skus as $sku)<option value="{{ $sku->id }}">{{ $sku->sku_code }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">仓库</label>
            <select class="form-select" name="warehouse_id" required>
                @foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">库位</label>
            <select class="form-select" name="location_id">
                <option value="">— 未指定 —</option>
                @foreach ($locationOptions as $loc)<option value="{{ $loc->id }}">{{ $loc->code }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3"><label class="form-label">批次号</label><input class="form-control" name="batch_no" required maxlength="64"></div>
        <div class="col-md-2"><label class="form-label">数量</label><input type="number" min="0" class="form-control" name="qty" required></div>
        <div class="col-md-2"><label class="form-label">生产日期</label><input type="date" class="form-control" name="produced_at"></div>
        <div class="col-md-2"><label class="form-label">效期</label><input type="date" class="form-control" name="expire_at"></div>
        <div class="col-md-2"><label class="form-label">锁定</label><select class="form-select" name="locked"><option value="0">正常</option><option value="1">锁定</option></select></div>
        <div class="col-md-12"><button class="btn btn-primary" type="submit">保存批次</button></div>
    </form>
</div></div>
@endsection
