<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthorizeEcPermission
{
    public function handle(Request $request, Closure $next, string $codes): Response
    {
        $user = auth('ec')->user();

        if (! $user) {
            return redirect()->guest(route('ec.login'));
        }

        $allowed = collect(explode(',', $codes))
            ->map(fn (string $code) => trim($code))
            ->filter()
            ->contains(fn (string $code) => $user->hasEcPermission($code));

        if (! $allowed) {
            if ($request->expectsJson()) {
                abort(403, '您没有访问该功能的权限');
            }

            $fallback = $user->hasEcPermission('dashboard.view')
                ? 'ec.dashboard'
                : ($user->hasEcPermission('system.audit.view') || $user->hasEcPermission('system.user.manage')
                    ? 'ec.console.home'
                    : 'ec.profile');

            return redirect()->route($fallback)
                ->with('error', '该页面不属于您的岗位，如有需要请联系管理员。');
        }

        return $next($request);
    }
}
