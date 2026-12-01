@csrf
@isset($method)
    @method($method)
@endisset

<div class="mb-3">
    <label for="name" class="form-label">岗位名称 <span aria-hidden="true">*</span></label>
    <input type="text" id="name" name="name" class="form-control @error('name') is-invalid @enderror"
           value="{{ old('name', $post->name ?? '') }}" required maxlength="50">
    @error('name')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
</div>

<div class="mb-3">
    <label for="code" class="form-label">岗位编码 <span aria-hidden="true">*</span></label>
    <input type="text" id="code" name="code" class="form-control @error('code') is-invalid @enderror"
           value="{{ old('code', $post->code ?? '') }}" required maxlength="30"
           autocomplete="off" autocapitalize="none" spellcheck="false">
    @error('code')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
</div>

<div class="mb-3">
    <label for="description" class="form-label">职责说明</label>
    <textarea id="description" name="description" rows="2"
              class="form-control @error('description') is-invalid @enderror" maxlength="200">{{ old('description', $post->description ?? '') }}</textarea>
    @error('description')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
</div>

<div class="mb-3">
    <label for="role_id" class="form-label">对应标准角色</label>
    <select id="role_id" name="role_id" class="form-select @error('role_id') is-invalid @enderror">
        <option value="">— 不绑定角色 —</option>
        @foreach ($roles as $role)
            <option value="{{ $role->id }}" @selected(old('role_id', $post->role_id ?? '') == $role->id)>
                {{ $role->name }}（{{ $role->code }}）
            </option>
        @endforeach
    </select>
    <div class="form-text">选定岗位后，账号角色即取该岗位绑定的标准角色；岗位名称允许与角色同名。</div>
    @error('role_id')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
</div>

<div class="row">
    <div class="col-md-6 mb-3">
        <label for="sort_order" class="form-label">排序</label>
        <input type="number" id="sort_order" name="sort_order" class="form-control"
               value="{{ old('sort_order', $post->sort_order ?? 0) }}" min="0" max="9999" inputmode="numeric">
    </div>
    <div class="col-md-6 mb-3">
        <label for="status" class="form-label">状态 <span aria-hidden="true">*</span></label>
        <select id="status" name="status" class="form-select @error('status') is-invalid @enderror" required>
            <option value="active" @selected(old('status', $post->status ?? 'active') === 'active')>启用</option>
            <option value="inactive" @selected(old('status', $post->status ?? 'active') === 'inactive')>停用</option>
        </select>
        @error('status')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
    </div>
</div>
