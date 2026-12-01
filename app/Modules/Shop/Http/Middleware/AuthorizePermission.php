<?php

namespace App\Modules\Shop\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 按权限码鉴权；超级管理员角色（super-admin）直通。
 *
 * 权限码可逗号分隔，命中其中任意一个即放行。
 * 无权访问不渲染 403 页面：页面请求回跳工作台并提示，AJAX 请求返回 JSON 403。
 */
class AuthorizePermission
{
    public function handle(Request $request, Closure $next, string $codes): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->guest(route('shop.login'));
        }

        $allowed = $user->isAdmin() || collect(explode(',', $codes))
            ->map(fn (string $code) => trim($code))
            ->filter()
            ->contains(fn (string $code) => $user->hasPermission($code));

        if (! $allowed) {
            if ($request->expectsJson()) {
                abort(403, '您没有访问该功能的权限');
            }

            return redirect()->route('shop.dashboard')->with('error', '您没有访问该功能的权限，如有需要请联系管理员。');
        }

        return $next($request);
    }
}
