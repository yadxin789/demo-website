@extends('erp::layouts.admin')

@section('title', '录入凭证')

@section('content')
<div class="card">
    <div class="card-header">录入记账凭证（借贷必须平衡）</div>
    <div class="card-body">
        @if ($periods->isEmpty())
            <div class="alert alert-warning mb-0">当前没有开放的会计期间，请先到「会计期间」创建再录入凭证。</div>
        @else
        <form method="POST" action="{{ route('erp.finance.gl.vouchers.store') }}">
            @csrf
            <div class="row g-3 mb-3">
                <div class="col-md-3">
                    <label class="form-label">会计期间</label>
                    <select name="period_code" class="form-select" required>
                        @foreach ($periods as $p)
                            <option value="{{ $p->period_code }}">{{ $p->period_code }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">凭证日期</label>
                    <input type="date" name="voucher_date" class="form-control" required value="{{ now()->toDateString() }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label">摘要</label>
                    <input name="summary" class="form-control" required placeholder="如：11 月销售收入确认">
                </div>
            </div>

            <table class="table table-bordered align-middle" id="voucherLines">
                <thead class="table-light">
                    <tr><th style="width:45%">科目</th><th style="width:22%">借方金额</th><th style="width:22%">贷方金额</th><th style="width:11%"></th></tr>
                </thead>
                <tbody>
                    @for ($i = 0; $i < 4; $i++)
                    <tr>
                        <td>
                            <select name="account_code[]" class="form-select">
                                <option value="">选择科目</option>
                                @foreach ($accounts as $a)
                                    <option value="{{ $a->account_code }}">{{ $a->account_code }} {{ $a->account_name }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td><input type="number" step="0.01" min="0" name="debit[]" class="form-control text-end"></td>
                        <td><input type="number" step="0.01" min="0" name="credit[]" class="form-control text-end"></td>
                        <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)">删除</button></td>
                    </tr>
                    @endfor
                </tbody>
                <tfoot>
                    <tr class="table-light">
                        <th class="text-end">合计</th>
                        <th class="text-end" id="sumDebit">0.00</th>
                        <th class="text-end" id="sumCredit">0.00</th>
                        <th></th>
                    </tr>
                </tfoot>
            </table>

            <div class="d-flex justify-content-between">
                <button type="button" class="btn btn-outline-secondary" onclick="addRow()">+ 增加分录</button>
                <button class="btn btn-primary">保存凭证</button>
            </div>
        </form>
        @endif
    </div>
</div>

@push('scripts')
<script>
function addRow() {
    const tbody = document.querySelector('#voucherLines tbody');
    const tpl = tbody.rows[0].cloneNode(true);
    tpl.querySelectorAll('input').forEach(i => i.value = '');
    tpl.querySelector('select').value = '';
    tbody.appendChild(tpl);
}
function removeRow(btn) {
    const tbody = document.querySelector('#voucherLines tbody');
    if (tbody.rows.length > 2) btn.closest('tr').remove();
    calc();
}
function calc() {
    let d = 0, c = 0;
    document.querySelectorAll('#voucherLines tbody tr').forEach(tr => {
        d += parseFloat(tr.querySelector('input[name="debit[]"]').value || 0);
        c += parseFloat(tr.querySelector('input[name="credit[]"]').value || 0);
    });
    document.getElementById('sumDebit').textContent = d.toFixed(2);
    document.getElementById('sumCredit').textContent = c.toFixed(2);
}
document.addEventListener('input', e => {
    if (e.target.matches('input[name="debit[]"], input[name="credit[]"]')) calc();
});
calc();
</script>
@endpush
@endsection
