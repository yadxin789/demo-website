<?php

namespace App\Modules\Shop\Http\Requests\System;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->route('status')?->id;

        return [
            'group' => ['required', 'string', 'max:30', Rule::in(['user', 'order', 'document'])],
            'code' => ['required', 'string', 'max:30', Rule::unique('statuses', 'code')->ignore($id)->where('group', $this->input('group'))],
            'name' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:200'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ];
    }

    public function messages(): array
    {
        return [
            'group.required' => '请选择状态分组',
            'code.required' => '请输入状态编码',
            'code.unique' => '该分组下状态编码已存在',
            'name.required' => '请输入状态名称',
        ];
    }
}
