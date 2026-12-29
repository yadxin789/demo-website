@extends('erp::layouts.admin')

@section('title', '会计科目')

@section('content')
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>会计科目（共 {{ $accounts->count() }} 个）</span>
        <form class="d-flex gap-1" method="GET">
            <input type="text" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="科目编码/名称">
            <button class="btn btn-sm btn-outline-secondary">搜索</button>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr><th>科目编码</th><th>科目名称</th><th>类型</th><th>余额方向</th><th>级次</th><th>状态</th><th>操作</th></tr>
            </thead>
            <tbody>
                @forelse ($accounts as $a)
                <tr>
                    <td class="font-monospace">{{ $a->account_code }}</td>
                    <td>{{ $a->account_name }}</td>
                    <td>{{ $types[$a->account_type] ?? $a->account_type }}</td>
                    <td>{{ $a->direction === 'debit' ? '借' : '贷' }}</td>
                    <td>{{ $a->level }}</td>
                    <td><span class="badge bg-{{ $a->is_active ? 'success' : 'secondary' }}">{{ $a->is_active ? '启用' : '停用' }}</span></td>
                    <td>
                        @can('finance.gl.manage')
                        <form method="POST" action="{{ route('erp.finance.gl.accounts.toggle', $a) }}" class="d-inline">
                            @csrf
                            <button class="btn btn-sm btn-outline-secondary">{{ $a->is_active ? '停用' : '启用' }}</button>
                        </form>
                        @endcan
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="text-center text-muted py-4">暂无会计科目</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@can('finance.gl.manage')
<div class="card">
    <div class="card-header">新增会计科目</div>
    <div class="card-body">
        <form method="POST" action="{{ route('erp.finance.gl.accounts.store') }}" class="row g-3">
            @csrf
            <div class="col-md-3">
                <label class="form-label">科目编码</label>
                <input name="account_code" class="form-control" required placeholder="1001">
            </div>
            <div class="col-md-4">
                <label class="form-label">科目名称</label>
                <input name="account_name" class="form-control" required placeholder="库存现金">
            </div>
            <div class="col-md-2">
                <label class="form-label">科目类型</label>
                <select name="account_type" class="form-select" required>
                    @foreach ($types as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">余额方向</label>
                <select name="direction" class="form-select"><option value="debit">借方</option><option value="credit">贷方</option></select>
            </div>
            <div class="col-md-1 d-flex align-items-end">
                <button class="btn btn-primary w-100">保存</button>
            </div>
            <div class="col-md-3">
                <label class="form-label">上级科目编码（可选）</label>
                <input name="parent_code" class="form-control" placeholder="1001">
            </div>
            <div class="col-md-9">
                <label class="form-label">备注</label>
                <input name="remark" class="form-control" placeholder="用途说明">
            </div>
        </form>
    </div>
</div>
@endcan
@endsection
