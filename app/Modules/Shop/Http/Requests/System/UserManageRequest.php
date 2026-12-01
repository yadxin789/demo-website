<?php

namespace App\Modules\Shop\Http\Requests\System;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserManageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $userId = $this->route('user')?->id;
        $isUpdate = $userId !== null;

        return [
            'name' => ['required', 'string', 'max:50'],
            'username' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_.]+$/', Rule::unique('users', 'username')->ignore($userId)],
            'email' => ['nullable', 'email', 'max:80', Rule::unique('users', 'email')->ignore($userId)],
            'phone' => ['nullable', 'string', 'max:30'],
            'post_id' => ['nullable', 'integer', Rule::exists('posts', 'id')],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => [Rule::exists('roles', 'id')],
            'password' => $isUpdate
                ? ['nullable', 'string', 'min:6', 'max:80', 'confirmed']
                : ['required', 'string', 'min:6', 'max:80', 'confirmed'],
            'password_confirmation' => [$isUpdate ? 'nullable' : 'required'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => '请输入姓名',
            'username.required' => '请输入登录账号',
            'username.unique' => '该登录账号已存在',
            'username.regex' => '登录账号只能包含字母、数字、下划线和点',
            'email.email' => '邮箱格式不正确',
            'email.unique' => '该邮箱已被使用',
            'password.min' => '密码至少 6 位',
            'password.confirmed' => '两次输入的密码不一致',
            'status.in' => '账号状态取值无效',
        ];
    }
}
