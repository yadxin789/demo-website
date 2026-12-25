@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head"><h1>客户分组</h1></div>

<div class="card ec-card mt-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>编码</th><th>分组</th><th>规则</th><th>备注</th></tr></thead>
            <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row->code }}</td>
                    <td>{{ $row->name }}</td>
                    <td>{{ $row->rule ?: '—' }}</td>
                    <td>{{ $row->remark ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-center text-muted py-5">暂无客户分组</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if (method_exists($rows, 'links'))<div class="card-footer bg-white border-top-0">{{ $rows->links() }}</div>@endif
</div>

<div class="card ec-card mt-3"><div class="card-body">
    <h6>新建分组</h6>
    <form method="POST" action="{{ route('ec.customer-group.store') }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-md-3"><label class="form-label">编码</label><input class="form-control" name="code" required maxlength="64"></div>
        <div class="col-md-3"><label class="form-label">分组名</label><input class="form-control" name="name" required maxlength="120"></div>
        <div class="col-md-3"><label class="form-label">规则说明</label><input class="form-control" name="rule" maxlength="255" placeholder="如：累计消费 ≥ 5000"></div>
        <div class="col-md-3"><label class="form-label">备注</label><input class="form-control" name="remark" maxlength="255"></div>
        <div class="col-md-12"><button class="btn btn-primary" type="submit">保存分组</button></div>
    </form>
</div></div>
@endsection
