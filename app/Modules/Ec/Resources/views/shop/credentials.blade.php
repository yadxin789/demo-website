@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h1 class="mb-0">店铺凭证：{{ $shop->name }}</h1>
    <div class="d-inline-flex gap-2">
        <a href="{{ route('ec.shop.show', $shop->id) }}" class="btn btn-outline-secondary btn-sm">返回店铺</a>
    </div>
</div>

<div class="card ec-card mt-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr>
                <th>类型</th><th>App Key（脱敏）</th><th>Token（脱敏）</th><th>授权状态</th><th>过期时间</th><th>最近校验</th>
            </tr></thead>
            <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row->credential_type }}</td>
                    <td>{{ $row->app_key_masked ?: '—' }}</td>
                    <td>{{ $row->token_masked ?: '—' }}</td>
                    <td>{{ $row->auth_status }}</td>
                    <td>{{ $row->expires_at ?: '—' }}</td>
                    <td>{{ $row->last_verified_at ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-5">暂无凭证</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

@foreach ($rows as $row)
<div class="card ec-card mt-3">
    <div class="card-header">维护凭证 #{{ $row->id }}</div>
    <div class="card-body">
        <form method="POST" action="{{ route('ec.shop.credential.update', [$shop->id, $row->id]) }}">
            @csrf @method('PATCH')
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">App Key（留空则不修改）</label>
                    <input class="form-control" name="app_key" placeholder="输入新的 App Key，仅做脱敏存储">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Token（留空则不修改）</label>
                    <input class="form-control" name="token" placeholder="输入新的 Token，仅做脱敏存储">
                </div>
                <div class="col-md-6">
                    <label class="form-label">授权状态</label>
                    <select class="form-select" name="auth_status">
                        @foreach (['authorized' => '已授权', 'expiring' => '即将过期', 'revoked' => '已撤销'] as $value => $label)
                            <option value="{{ $value }}" @selected($row->auth_status === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">过期时间</label>
                    <input type="date" class="form-control" name="expires_at" value="{{ $row->expires_at ? \Illuminate\Support\Carbon::parse($row->expires_at)->format('Y-m-d') : '' }}">
                </div>
                <div class="col-md-12">
                    <label class="form-label">备注</label>
                    <textarea class="form-control" name="remark" rows="2">{{ $row->remark }}</textarea>
                </div>
            </div>
            <div class="mt-3">
                <button class="btn btn-primary" type="submit">保存凭证</button>
                <span class="text-muted ms-2">演示环境不发起真实平台授权，凭证仅脱敏保存在本地库。</span>
            </div>
        </form>
    </div>
</div>
@endforeach
@endsection
