@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head"><h1>补货建议 / 库存预警</h1></div>
<div class="card ec-card mt-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>SKU</th><th>仓库</th><th>可用</th><th>安全下限</th><th>安全上限</th><th>缺口</th><th>建议补货量</th><th>参考单价</th></tr></thead>
            <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row->sku_code }}</td>
                    <td>{{ $row->warehouse_name }}</td>
                    <td><span class="text-danger fw-semibold">{{ $row->available_qty }}</span></td>
                    <td>{{ $row->safety_min }}</td>
                    <td>{{ $row->safety_max }}</td>
                    <td>{{ $row->gap_qty }}</td>
                    <td><span class="badge bg-warning text-dark">{{ $row->suggested_qty }}</span></td>
                    <td>¥{{ number_format((float) $row->sale_price, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted py-5">当前无低于安全下限的 SKU</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if (method_exists($rows, 'links'))<div class="card-footer bg-white border-top-0">{{ $rows->links() }}</div>@endif
</div>
<div class="text-muted small mt-2">建议补货量口径：补至安全上限；缺口 = 安全下限 − 可用。可据此在「采购申请」发起补货。</div>
@endsection
