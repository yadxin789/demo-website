@extends('ec::layouts.app')
@section('title', '平台账号授权')
@section('content')
<div class="ec-page-head"><h1>平台账号授权</h1></div>
<div class="card ec-card mb-3">
    <div class="card-body text-muted small">
        当前适配器驱动：<strong>{{ config('ec.adapters.driver', 'local') }}</strong>；演示环境全部为本地模拟，不发起真实 OAuth 或外网请求，凭证仅脱敏展示。
    </div>
</div>
<div class="card ec-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr>
                <th>平台</th><th>店铺</th><th>账号</th><th>授权方式</th><th>凭证（脱敏）</th>
                <th>授权状态</th><th>过期时间</th><th>最近校验</th><th class="text-end">操作</th>
            </tr></thead>
            <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row->platform_name ?? '—' }}</td>
                    <td>{{ $row->shop_name ?? '—' }}</td>
                    <td>{{ $row->account_name }}</td>
                    <td>{{ $row->auth_type }}</td>
                    <td>{{ $row->app_key_masked }} / {{ $row->token_masked }}</td>
                    <td><span class="badge bg-{{ $row->auth_status === 'authorized' ? 'success' : ($row->auth_status === 'revoked' ? 'secondary' : 'warning') }}">{{ $row->auth_status }}</span></td>
                    <td>{{ $row->expires_at ?? '—' }}</td>
                    <td>{{ $row->last_verified_at ?? '—' }}</td>
                    <td class="text-end">
                        <div class="d-inline-flex gap-2 justify-content-end">
                            <form method="POST" action="{{ route('ec.connector.account.test', $row->id) }}" class="d-inline">
                                @csrf<button type="submit" class="btn btn-sm btn-outline-primary">校验</button>
                            </form>
                            <form method="POST" action="{{ route('ec.connector.account.refresh', $row->id) }}" class="d-inline">
                                @csrf<button type="submit" class="btn btn-sm btn-outline-secondary">刷新令牌</button>
                            </form>
                            <form method="POST" action="{{ route('ec.connector.account.revoke', $row->id) }}" class="d-inline" onsubmit="return confirm('确定撤销该账号授权？')">
                                @csrf<button type="submit" class="btn btn-sm btn-outline-danger">撤销</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-center text-muted py-5">暂无平台账号</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
