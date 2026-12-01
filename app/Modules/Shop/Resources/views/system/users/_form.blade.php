@php($assignedRoleIds = old('role_ids', isset($user) ? $user->roles->pluck('id')->all() : []))
@csrf
@isset($method)
    @method($method)
@endisset

<div class="mb-3">
    <label for="name" class="form-label">姓名 <span aria-hidden="true">*</span></label>
    <input type="text" id="name" name="name" class="form-control @error('name') is-invalid @enderror"
           value="{{ old('name', $user->name ?? '') }}" required maxlength="50">
    @error('name')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
</div>

<div class="mb-3">
    <label for="username" class="form-label">登录账号 <span aria-hidden="true">*</span></label>
    <input type="text" id="username" name="username" class="form-control @error('username') is-invalid @enderror"
           value="{{ old('username', $user->username ?? '') }}" required maxlength="30"
           autocomplete="off" autocapitalize="none" spellcheck="false">
    @error('username')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
</div>

<div class="mb-3">
    <label for="email" class="form-label">邮箱</label>
    <input type="email" id="email" name="email" class="form-control @error('email') is-invalid @enderror"
           value="{{ old('email', $user->email ?? '') }}" maxlength="80">
    @error('email')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
</div>

<div class="mb-3">
    <label for="phone" class="form-label">手机号</label>
    <input type="text" id="phone" name="phone" class="form-control @error('phone') is-invalid @enderror"
           value="{{ old('phone', $user->phone ?? '') }}" maxlength="30">
    @error('phone')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
</div>

<div class="row">
    <div class="col-md-6 mb-3">
        <label for="post_id" class="form-label">岗位</label>
        <select id="post_id" name="post_id" class="form-select @error('post_id') is-invalid @enderror">
            <option value="">— 不指定 —</option>
            @foreach ($posts as $post)
                <option value="{{ $post->id }}" @selected(old('post_id', $user->post_id ?? '') == $post->id)>
                    {{ $post->name }}
                </option>
            @endforeach
        </select>
        @error('post_id')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6 mb-3">
        <label for="status" class="form-label">账号状态 <span aria-hidden="true">*</span></label>
        <select id="status" name="status" class="form-select @error('status') is-invalid @enderror" required>
            <option value="active" @selected(old('status', $user->status ?? 'active') === 'active')>启用</option>
            <option value="inactive" @selected(old('status', $user->status ?? 'active') === 'inactive')>停用</option>
        </select>
        @error('status')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
    </div>
</div>

<fieldset class="mb-3">
    <legend class="form-label">分配角色</legend>
    <div class="d-flex flex-wrap gap-3">
        @foreach ($roles as $role)
            <div class="form-check">
                <input type="checkbox" id="role-{{ $role->id }}" name="role_ids[]" value="{{ $role->id }}"
                       class="form-check-input" @checked(in_array($role->id, $assignedRoleIds, true))>
                <label class="form-check-label" for="role-{{ $role->id }}">{{ $role->name }}</label>
            </div>
        @endforeach
    </div>
    @error('role_ids.*')<div class="invalid-feedback d-block" role="alert">{{ $message }}</div>@enderror
</fieldset>

<div class="row">
    <div class="col-md-6 mb-3">
        <label for="password" class="form-label">{{ isset($user) ? '新密码（留空不修改）' : '密码' }} <span aria-hidden="true">*</span></label>
        <input type="password" id="password" name="password" class="form-control @error('password') is-invalid @enderror"
               minlength="6" maxlength="80" autocomplete="new-password">
        @error('password')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6 mb-3">
        <label for="password_confirmation" class="form-label">确认密码</label>
        <input type="password" id="password_confirmation" name="password_confirmation" class="form-control"
               minlength="6" maxlength="80" autocomplete="new-password">
    </div>
</div>
