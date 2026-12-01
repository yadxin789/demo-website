<?php

namespace App\Modules\Shop\Http\Controllers\System;

use App\Modules\Shop\Http\Controllers\Controller;
use App\Modules\Shop\Http\Requests\System\UserManageRequest;
use App\Modules\Shop\Models\Post;
use App\Modules\Shop\Models\Role;
use App\Modules\Shop\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * 用户管理：账号新建 / 停用启用 / 重置密码 / 分配角色与岗位。
 * 仅持有 admin.user.manage 权限的后台管理员可访问。
 */
class UserManageController extends Controller
{
    public function index(): View
    {
        $users = User::with('roles', 'post')->orderByDesc('id')->get();

        return view('shop::system.users.index', compact('users'));
    }

    public function create(): View
    {
        return view('shop::system.users.create', [
            'roles' => Role::orderBy('id')->get(),
            'posts' => Post::orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function store(UserManageRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $roleIds = $data['role_ids'] ?? [];
        unset($data['role_ids'], $data['password_confirmation']);
        $data['password'] = Hash::make($data['password']);

        $user = User::create($data);
        $user->roles()->sync($roleIds);

        return redirect()->route('shop.admin.users.index')->with('status', "账号 {$user->name} 已创建");
    }

    public function edit(User $user): View
    {
        $user->load('roles', 'post');

        return view('shop::system.users.edit', [
            'user' => $user,
            'roles' => Role::orderBy('id')->get(),
            'posts' => Post::orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function update(UserManageRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        $roleIds = $data['role_ids'] ?? [];
        unset($data['role_ids']);

        if (empty($data['password'])) {
            unset($data['password'], $data['password_confirmation']);
        } else {
            $data['password'] = Hash::make($data['password']);
            unset($data['password_confirmation']);
        }

        $user->update($data);
        $user->roles()->sync($roleIds);

        return redirect()->route('shop.admin.users.index')->with('status', "账号 {$user->name} 已更新");
    }

    public function destroy(User $user): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return redirect()->route('shop.admin.users.index')->with('error', '不能删除当前登录的账号');
        }

        $user->roles()->detach();
        $user->delete();

        return redirect()->route('shop.admin.users.index')->with('status', '账号已删除');
    }
}
