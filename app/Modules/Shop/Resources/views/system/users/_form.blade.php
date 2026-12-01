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
            <option value="" data-role-name="">— 不指定 —</option>
            @foreach ($posts as $post)
                <option value="{{ $post->id }}" data-role-name="{{ $post->role?->name ?? '' }}"
                    @selected(old('post_id', $user->post_id ?? '') == $post->id)>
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

<div class="mb-3">
    <label class="form-label">对应角色</label>
    <div id="derived-role" class="form-control-plaintext border rounded px-3 py-2 bg-light">
        @php
            $currentRoleName = '';
            if (isset($user) && $user->roles->isNotEmpty()) {
                $currentRoleName = $user->roles->first()->name;
            }
        @endphp
        <span id="derived-role-text">{{ $currentRoleName ?: '随所选岗位自动确定' }}</span>
    </div>
    <div class="form-text">角色由所选岗位绑定的标准角色自动确定，无需手动分配；更换岗位后角色随之变更。</div>
</div>

@push('scripts')
<script>
    (function () {
        const postSelect = document.getElementById('post_id');
        const roleText = document.getElementById('derived-role-text');
        if (!postSelect || !roleText) return;
        const sync = () => {
            const option = postSelect.selectedOptions[0];
            const name = option ? option.dataset.roleName : '';
            roleText.textContent = name || '随所选岗位自动确定';
        };
        postSelect.addEventListener('change', sync);
        sync();
    })();
</script>
@endpush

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
