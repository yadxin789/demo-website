@csrf
@isset($method)
    @method($method)
@endisset

<div class="row">
    <div class="col-md-6 mb-3">
        <label for="group" class="form-label">状态分组 <span aria-hidden="true">*</span></label>
        <select id="group" name="group" class="form-select @error('group') is-invalid @enderror" required>
            @foreach (['user' => '账号状态', 'order' => '单据状态', 'document' => '凭证状态'] as $value => $label)
                <option value="{{ $value }}" @selected(old('group', $status->group ?? 'user') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @error('group')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6 mb-3">
        <label for="code" class="form-label">状态编码 <span aria-hidden="true">*</span></label>
        <input type="text" id="code" name="code" class="form-control @error('code') is-invalid @enderror"
               value="{{ old('code', $status->code ?? '') }}" required maxlength="30"
               autocomplete="off" autocapitalize="none" spellcheck="false">
        @error('code')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
    </div>
</div>

<div class="mb-3">
    <label for="name" class="form-label">状态名称 <span aria-hidden="true">*</span></label>
    <input type="text" id="name" name="name" class="form-control @error('name') is-invalid @enderror"
           value="{{ old('name', $status->name ?? '') }}" required maxlength="50">
    @error('name')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
</div>

<div class="mb-3">
    <label for="description" class="form-label">说明</label>
    <textarea id="description" name="description" rows="2"
              class="form-control @error('description') is-invalid @enderror" maxlength="200">{{ old('description', $status->description ?? '') }}</textarea>
    @error('description')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
</div>

<div class="row">
    <div class="col-md-6 mb-3">
        <label for="sort_order" class="form-label">排序</label>
        <input type="number" id="sort_order" name="sort_order" class="form-control"
               value="{{ old('sort_order', $status->sort_order ?? 0) }}" min="0" max="9999" inputmode="numeric">
    </div>
    <div class="col-md-6 mb-3">
        <label for="status" class="form-label">启用状态 <span aria-hidden="true">*</span></label>
        <select id="status" name="status" class="form-select @error('status') is-invalid @enderror" required>
            <option value="active" @selected(old('status', $status->status ?? 'active') === 'active')>启用</option>
            <option value="inactive" @selected(old('status', $status->status ?? 'active') === 'inactive')>停用</option>
        </select>
        @error('status')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
    </div>
</div>
