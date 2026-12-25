@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head">
    <h1>多币种与汇率</h1>
</div>

<div class="card ec-card mt-3">
    <div class="card-header">币种列表</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>编码</th><th>名称</th><th>符号</th><th>小数位</th><th>基准币</th><th>状态</th></tr></thead>
            <tbody>
            @forelse ($currencies as $row)
                <tr>
                    <td>{{ $row->code }}</td>
                    <td>{{ $row->name }}</td>
                    <td>{{ $row->symbol ?: '—' }}</td>
                    <td>{{ $row->decimal_places }}</td>
                    <td>{{ $row->is_base ? '是' : '否' }}</td>
                    <td>{{ $row->status }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-5">暂无币种</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card ec-card mt-3"><div class="card-body">
    <h6>添加币种</h6>
    <form method="POST" action="{{ route('ec.currency.store') }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-md-3"><label class="form-label">编码</label><input class="form-control" name="code" required maxlength="8"></div>
        <div class="col-md-3"><label class="form-label">名称</label><input class="form-control" name="name" required maxlength="60"></div>
        <div class="col-md-2"><label class="form-label">符号</label><input class="form-control" name="symbol" maxlength="8"></div>
        <div class="col-md-2"><label class="form-label">小数位</label><input type="number" class="form-control" name="decimal_places" min="0" max="4" value="2"></div>
        <div class="col-md-2">
            <label class="form-label">状态</label>
            <select class="form-select" name="status"><option value="active">启用</option><option value="disabled">停用</option></select>
        </div>
        <div class="col-md-12"><button class="btn btn-primary" type="submit">保存币种</button></div>
    </form>
</div></div>

<div class="card ec-card mt-3">
    <div class="card-header">汇率列表（基准币 → 目标币）</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>基准币</th><th>目标币</th><th>汇率</th><th>日期</th><th>来源</th><th>状态</th></tr></thead>
            <tbody>
            @forelse ($rates as $row)
                <tr>
                    <td>{{ $row->base_code }}</td>
                    <td>{{ $row->target_code }}</td>
                    <td>{{ $row->rate }}</td>
                    <td>{{ $row->rate_date }}</td>
                    <td>{{ $row->source }}</td>
                    <td>{{ $row->status }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-5">暂无汇率</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if (method_exists($rates, 'links'))
        <div class="card-footer bg-white border-top-0">{{ $rates->links() }}</div>
    @endif
</div>

<div class="card ec-card mt-3"><div class="card-body">
    <h6>录入汇率</h6>
    <form method="POST" action="{{ route('ec.rate.store') }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-md-2"><label class="form-label">基准币</label><input class="form-control" name="base_code" required maxlength="8" placeholder="CNY"></div>
        <div class="col-md-2"><label class="form-label">目标币</label><input class="form-control" name="target_code" required maxlength="8" placeholder="USD"></div>
        <div class="col-md-2"><label class="form-label">汇率</label><input type="number" step="0.000001" min="0.000001" class="form-control" name="rate" required></div>
        <div class="col-md-2"><label class="form-label">日期</label><input type="date" class="form-control" name="rate_date" required></div>
        <div class="col-md-2">
            <label class="form-label">状态</label>
            <select class="form-select" name="status"><option value="active">生效</option><option value="disabled">停用</option></select>
        </div>
        <div class="col-md-12"><button class="btn btn-primary" type="submit">保存汇率</button></div>
    </form>
</div></div>
@endsection
