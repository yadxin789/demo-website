@extends('mes::layouts.app')

@section('title', '代理管理')
@section('sub', '有期限的角色代理 · 全程审计')

@section('content')
    @if (session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="row g-3">
        <div class="col-12 col-xl-4">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white"><strong>新增代理</strong></div>
                <div class="card-body">
                    <form method="post" action="{{ route('mes.system.delegations.store') }}">
                        @csrf
                        <div class="mb-2">
                            <label class="form-label">原负责人</label>
                            <select name="delegator_id" class="form-select form-select-sm" required>
                                <option value="">请选择</option>
                                @foreach ($users as $user)
                                    <option value="{{ $user->id }}" @selected(old('delegator_id') == $user->id)>{{ $user->name }}（{{ $user->username }}）</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">代理人</label>
                            <select name="delegatee_id" class="form-select form-select-sm" required>
                                <option value="">请选择</option>
                                @foreach ($users as $user)
                                    <option value="{{ $user->id }}" @selected(old('delegatee_id') == $user->id)>{{ $user->name }}（{{ $user->username }}）</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">代理角色</label>
                            <select name="role_name" class="form-select form-select-sm" required>
                                <option value="">请选择</option>
                                @foreach ($roles as $role)
                                    <option value="{{ $role }}" @selected(old('role_name') === $role)>{{ $role }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label">开始</label>
                                <input type="datetime-local" name="starts_at" class="form-control form-control-sm" value="{{ old('starts_at', now()->format('Y-m-d\TH:i')) }}" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label">结束</label>
                                <input type="datetime-local" name="ends_at" class="form-control form-control-sm" value="{{ old('ends_at', now()->addDays(7)->format('Y-m-d\TH:i')) }}" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">原因</label>
                            <input name="reason" class="form-control form-control-sm" value="{{ old('reason') }}" maxlength="255" placeholder="如：出差、请假">
                        </div>
                        <button class="btn btn-primary btn-sm w-100">授权代理</button>
                        <div class="form-text mt-2">最长 30 天；到期自动失效；撤销与授权都写审计日志。</div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-8">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white d-flex">
                    <strong>代理记录</strong>
                    <span class="ms-auto small text-muted">共 {{ $delegations->total() }} 条</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                        <tr>
                            <th>原负责人 → 代理人</th>
                            <th>角色</th>
                            <th>有效期</th>
                            <th>状态</th>
                            <th>原因</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse ($delegations as $delegation)
                            <tr>
                                <td>
                                    {{ $delegation->delegator?->name ?? '—' }}
                                    <i class="fa-solid fa-arrow-right-long mx-1 text-muted"></i>
                                    {{ $delegation->delegatee?->name ?? '—' }}
                                </td>
                                <td><code>{{ $delegation->role_name }}</code></td>
                                <td class="small">
                                    {{ $delegation->starts_at?->format('Y-m-d H:i') ?? '—' }}
                                    <br>至 {{ $delegation->ends_at?->format('Y-m-d H:i') ?? '—' }}
                                </td>
                                <td>
                                    @php($tone = ['active' => 'success', 'expired' => 'secondary', 'revoked' => 'danger'][$delegation->status] ?? 'secondary')
                                    <span class="badge text-bg-{{ $tone }}">{{ $delegation->status }}</span>
                                </td>
                                <td class="small">{{ $delegation->reason ?? '—' }}</td>
                                <td class="text-end">
                                    @if ($delegation->status === 'active')
                                        <form method="post" action="{{ route('mes.system.delegations.revoke', $delegation) }}" onsubmit="return confirm('确认撤销这条代理？')">
                                            @csrf
                                            @method('delete')
                                            <button class="btn btn-sm btn-outline-danger">撤销</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">还没有代理记录。</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($delegations->hasPages())
                    <div class="card-footer bg-white">{{ $delegations->links() }}</div>
                @endif
            </div>
        </div>
    </div>
@endsection
