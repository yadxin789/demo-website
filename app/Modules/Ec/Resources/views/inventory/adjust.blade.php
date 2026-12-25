@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h1 class="mb-0">库存调整</h1>
    <a href="{{ route('ec.inventory.index') }}" class="btn btn-outline-secondary btn-sm">返回台账</a>
</div>
<div class="card ec-card mt-3"><div class="card-body">
    <form method="POST" action="{{ route('ec.inventory.adjust.store') }}">
        @csrf
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">仓库</label>
                <select class="form-select" name="warehouse_id" required>
                    <option value="">请选择仓库</option>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">单据类型</label>
                <select class="form-select" name="type" required>
                    <option value="inbound">入库</option>
                    <option value="outbound">出库</option>
                    <option value="adjust">盘点调整</option>
                </select>
            </div>
        </div>

        <div class="mt-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <label class="form-label mb-0">明细行</label>
                <button type="button" class="btn btn-outline-primary btn-sm" id="add-line">+ 添加一行</button>
            </div>
            <table class="table table-bordered align-middle" id="lines-table">
                <thead><tr><th style="width:55%">SKU</th><th style="width:30%">数量</th><th style="width:15%"></th></tr></thead>
                <tbody>
                </tbody>
            </table>
        </div>

        <div class="row g-3">
            <div class="col-md-12">
                <label class="form-label">备注</label>
                <input class="form-control" name="remark" maxlength="255">
            </div>
        </div>
        <div class="mt-4"><button class="btn btn-primary" type="submit">提交入账</button></div>
    </form>
</div></div>

<script>
const skus = @json($skus->map(fn ($s) => ['id' => $s->id, 'code' => $s->sku_code]));
const tbody = document.querySelector('#lines-table tbody');
function addLine() {
    const tr = document.createElement('tr');
    const options = skus.map(s => `<option value="${s.id}">${s.code}</option>`).join('');
    tr.innerHTML = `
        <td><select class="form-select" name="items[][sku_id]" required><option value="">请选择 SKU</option>${options}</select></td>
        <td><input type="number" class="form-control" name="items[][quantity]" min="1" required></td>
        <td><button type="button" class="btn btn-outline-danger btn-sm remove-line">删除</button></td>`;
    tbody.appendChild(tr);
}
document.getElementById('add-line').addEventListener('click', addLine);
tbody.addEventListener('click', e => {
    if (e.target.classList.contains('remove-line')) {
        e.target.closest('tr').remove();
    }
});
addLine();
</script>
@endsection
