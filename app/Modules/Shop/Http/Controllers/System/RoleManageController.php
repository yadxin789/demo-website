<?php

namespace App\Modules\Shop\Http\Controllers\System;

use App\Modules\Shop\Http\Controllers\Controller;
use App\Modules\Shop\Models\Permission;
use App\Modules\Shop\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * 角色管理：角色定义与角色—权限矩阵配置。
 * 角色是权限集合；岗位（组织编制）在岗位字典中维护。
 */
class RoleManageController extends Controller
{
    public function index(): View
    {
        $roles = Role::withCount(['permissions', 'users'])->orderBy('id')->get();

        return view('shop::system.roles.index', compact('roles'));
    }

    public function edit(Role $role): View
    {
        $role->load('permissions');
        $permissions = Permission::orderBy('module')->orderBy('id')->get()->groupBy('module');

        return view('shop::system.roles.edit', compact('role', 'permissions'));
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:200'],
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => [Rule::exists('permissions', 'id')],
        ]);

        $role->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
        ]);
        $role->permissions()->sync($data['permission_ids'] ?? []);

        return redirect()->route('shop.admin.roles.index')->with('status', "角色 {$role->name} 权限已更新");
    }
}
