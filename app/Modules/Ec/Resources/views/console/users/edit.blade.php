@extends('system.layout')
@section('title', '编辑用户')
@section('sub', '账号资料、部门岗位归属与启用状态')

@section('content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>编辑账号 #{{ $target->id }} · {{ $target->username }}</span>
        <a class="btn btn-sm btn-outline-secondary" href="{{ $consoleBase }}/users">返回用户列表</a>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('ec.console.users.update', $target->id) }}">
            @csrf @method('PATCH')
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">姓名</label>
                    <input class="form-control @error('name') is-invalid @enderror" name="name"
                           value="{{ old('name', $target->name) }}" required maxlength="120">
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">登录账号</label>
                    <input class="form-control" value="{{ $target->username }}" disabled>
                </div>
                <div class="col-md-6">
                    <label class="form-label">邮箱</label>
                    <input class="form-control @error('email') is-invalid @enderror" type="email" name="email"
                           value="{{ old('email', $target->email) }}" required maxlength="190">
                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">岗位</label>
                    <select class="form-select @error('position_id') is-invalid @enderror" name="position_id" id="ecUserPosition" required>
                        @foreach ($positions as $position)
                            <option value="{{ $position->id }}"
                                    data-role="{{ $position->role_code }}"
                                    data-department="{{ $departments->firstWhere('id', $position->department_id)?->name ?? '—' }}"
                                    @selected((int) old('position_id', $target->position_id) === (int) $position->id)>
                                {{ $position->name }}（{{ $position->role_code }}）
                            </option>
                        @endforeach
                    </select>
                    @error('position_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">角色由岗位派生，岗位调整后角色自动同步。</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">所属部门</label>
                    <input class="form-control" id="ecUserDepartment" value="{{ $target->department?->name ?? '—' }}" disabled>
                </div>
                <div class="col-md-6">
                    <label class="form-label">当前角色</label>
                    <input class="form-control" id="ecUserRole" value="{{ $target->roleLabel() }}" disabled>
                </div>
                <div class="col-md-6">
                    <label class="form-label">状态</label>
                    <select class="form-select @error('status') is-invalid @enderror" name="status" required>
                        <option value="active" @selected(old('status', $target->status) === 'active')>启用</option>
                        <option value="disabled" @selected(old('status', $target->status) === 'disabled')>停用</option>
                    </select>
                    @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="mt-4 d-flex gap-2">
                <button class="btn btn-primary" type="submit">保存</button>
                <a class="btn btn-outline-secondary" href="{{ $consoleBase }}/users">取消</a>
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
<script>
    (function () {
        var select = document.getElementById('ecUserPosition');
        if (!select) return;
        var roleMap = @json(\App\Modules\Ec\Database\Seeders\RoleSeeder::ROLES);
        select.addEventListener('change', function () {
            var option = select.options[select.selectedIndex];
            document.getElementById('ecUserRole').value = roleMap[option.dataset.role] || option.dataset.role;
            document.getElementById('ecUserDepartment').value = option.dataset.department || '—';
        });
    })();
</script>
@endsection
