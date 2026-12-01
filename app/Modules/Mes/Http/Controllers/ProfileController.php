<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * MES 登录用户自助：个人资料与修改密码（顶栏用户名下拉进入）。
 *
 * 只允许操作当前登录的 mes 守卫账号，不提供管理员代改入口。
 */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('mes::profile.edit', [
            'user' => auth('mes')->user(),
            'focus' => $request->query('focus'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ], [], [
            'name' => '姓名',
        ]);

        auth('mes')->user()->update([
            'name' => $data['name'],
        ]);

        return back()->with('status', '个人资料已更新。');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ], [], [
            'current_password' => '当前密码',
            'password' => '新密码',
        ]);

        $user = auth('mes')->user();

        if (! Hash::check($data['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => '当前密码不正确。'])->withInput();
        }

        $user->update([
            'password' => $data['password'],
        ]);

        return back()->with('status', '密码已更新，下次登录请使用新密码。');
    }
}
