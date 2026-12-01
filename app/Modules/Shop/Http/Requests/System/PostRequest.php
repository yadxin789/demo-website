<?php

namespace App\Modules\Shop\Http\Requests\System;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->route('post')?->id;

        return [
            'code' => ['required', 'string', 'max:30', Rule::unique('posts', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:200'],
            'role_id' => ['nullable', 'integer', Rule::exists('roles', 'id')],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => '请输入岗位编码',
            'code.unique' => '该岗位编码已存在',
            'name.required' => '请输入岗位名称',
        ];
    }
}
