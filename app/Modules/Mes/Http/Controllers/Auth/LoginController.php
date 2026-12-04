<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers\Auth;

use App\Modules\Mes\Http\Controllers\Controller;
use App\Modules\Mes\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * MES 独立登录（HC-11：不进门户统一登录，不做 SSO）。
 *
 * 账号可以是邮箱或用户名，密码统一 123456（只在 Seeder 里写，HC-13）。
 */
class LoginController extends Controller
{
    public function show(): View|RedirectResponse
    {
        if (Auth::guard('mes')->check()) {
            return redirect()->route('mes.dashboard');
        }

        return view('mes::auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'account' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string'],
        ], [], [
            'account' => '账号',
            'password' => '密码',
        ]);

        // S9：邮箱或用户名均可登录（HC-42）。原实现是"邮箱或姓名"，姓名不是账号，容易误登。
        $field = filter_var($data['account'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        // 停用账号：密码正确时给明确提示，避免用户反复尝试；密码错误仍按通用错误处理。
        $candidate = User::query()->where($field, $data['account'])->first();
        if ($candidate && $candidate->status !== 'active' && Hash::check($data['password'], $candidate->password)) {
            return back()
                ->withInput($request->only('account'))
                ->withErrors(['account' => '请联系管理员激活账户']);
        }

        $ok = Auth::guard('mes')->attempt([
            $field => $data['account'],
            'password' => $data['password'],
            'status' => 'active',
        ], $request->boolean('remember'));

        if (! $ok) {
            return back()
                ->withInput($request->only('account'))
                ->withErrors(['account' => '账号或密码不正确']);
        }

        $request->session()->regenerate();

        return redirect()->intended(route('mes.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('mes')->logout();

        // 只清本 guard 的登录态，不销毁整个会话（同一浏览器里其它产品可能还登着）
        $request->session()->forget('login_mes_'.sha1('App\\Modules\\Mes\\Models\\User'));

        return redirect()->route('mes.login')->with('status', '已退出登录');
    }
}
