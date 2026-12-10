<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers\Auth;

use App\Modules\Ec\Http\Controllers\Controller;
use App\Modules\Ec\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(): View|RedirectResponse
    {
        if (Auth::guard('ec')->check()) {
            return redirect()->route('ec.dashboard');
        }

        return view('ec::auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'account' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string'],
        ], [], ['account' => '账号', 'password' => '密码']);

        $field = filter_var($data['account'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $candidate = User::query()->where($field, $data['account'])->first();

        if ($candidate && $candidate->status !== 'active' && Hash::check($data['password'], $candidate->password)) {
            return back()->withInput($request->only('account'))->withErrors(['account' => '请联系管理员激活账户']);
        }

        $ok = Auth::guard('ec')->attempt([
            $field => $data['account'],
            'password' => $data['password'],
            'status' => 'active',
        ], $request->boolean('remember'));

        if (! $ok) {
            return back()->withInput($request->only('account'))->withErrors(['account' => '账号或密码不正确']);
        }

        $request->session()->regenerate();
        $candidate?->forceFill(['last_login_at' => now()])->save();

        $ecUser = Auth::guard('ec')->user();
        $landing = route('ec.profile');

        if ($ecUser && $ecUser->hasEcPermission('dashboard.view')) {
            $landing = route('ec.dashboard');
        } elseif ($ecUser && (
            $ecUser->hasEcPermission('system.user.manage')
            || $ecUser->hasEcPermission('system.role.manage')
            || $ecUser->hasEcPermission('system.audit.view')
        )) {
            $landing = route('ec.console.home');
        }

        return redirect($landing);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('ec')->logout();
        $request->session()->forget('login_ec_' . sha1('App\\Modules\\Ec\\Models\\User'));

        return redirect()->route('ec.login')->with('status', '已退出登录');
    }
}
