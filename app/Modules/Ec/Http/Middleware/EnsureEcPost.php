<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * 岗位守卫：账号必须挂在启用中的岗位上，且角色由岗位派生。
 *
 * 岗位被停用、岗位与角色不一致时，直接结束会话，避免跨岗位串用界面。
 */
class EnsureEcPost
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('ec')->user();

        if (! $user) {
            return redirect()->guest(route('ec.login'));
        }

        $position = $user->position;

        if (! $position || $position->status !== 'active') {
            return $this->reject($request, '您的岗位已停用，请联系系统管理员');
        }

        if ($user->roleCode() !== $position->role_code) {
            return $this->reject($request, '账号岗位与角色不一致，请联系系统管理员');
        }

        return $next($request);
    }

    private function reject(Request $request, string $message): Response
    {
        Auth::guard('ec')->logout();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            abort(403, $message);
        }

        return redirect()->route('ec.login')->withErrors(['account' => $message]);
    }
}
