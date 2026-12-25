@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head">
    <h1>供应商档案</h1>
</div>
<div class="card ec-card mt-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>编码</th><th>名称</th><th>联系人</th><th>电话</th><th>结算方式</th><th>状态</th><th class="text-end">操作</th></tr></thead>
            <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row->code }}</td><td>{{ $row->name }}</td>
                    <td>{{ $row->contact ?: '—' }}</td><td>{{ $row->phone ?: '—' }}</td>
                    <td>{{ $row->settlement_method ?: '—' }}</td><td>{{ $row->status }}</td>
                    <td class="text-end">
                        <form method="POST" action="{{ route('ec.supplier.toggle', $row->id) }}" class="d-inline">
                            @csrf
                            <button class="btn btn-sm btn-outline-secondary" type="submit">{{ $row->status === 'active' ? '停用' : '启用' }}</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-5">暂无供应商</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if (method_exists($rows, 'links'))<div class="card-footer bg-white border-top-0">{{ $rows->links() }}</div>@endif
</div>

<div class="card ec-card mt-3"><div class="card-body">
    <h6>新建供应商</h6>
    <form method="POST" action="{{ route('ec.supplier.store') }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-md-2"><label class="form-label">编码</label><input class="form-control" name="code" required maxlength="64"></div>
        <div class="col-md-3"><label class="form-label">名称</label><input class="form-control" name="name" required maxlength="160"></div>
        <div class="col-md-2"><label class="form-label">联系人</label><input class="form-control" name="contact" maxlength="120"></div>
        <div class="col-md-2"><label class="form-label">电话</label><input class="form-control" name="phone" maxlength="40"></div>
        <div class="col-md-2"><label class="form-label">结算方式</label><input class="form-control" name="settlement_method" maxlength="40"></div>
        <div class="col-md-12"><button class="btn btn-primary" type="submit">保存供应商</button></div>
    </form>
</div></div>
@endsection
