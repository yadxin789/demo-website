<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * MES 按权限码鉴权（guard = mes）。
 *
 * 权限码逗号分隔，命中任意一个即放行；无权访问时页面请求回工作台并提示，
 * AJAX 请求返回 JSON 403。系统管理员仅持有 system.manage 等后台权限，
 * 不直通前台业务，保证后台与前台业务域不重叠。
 */
class AuthorizeMesPermission
{
    public function handle(Request $request, Closure $next, string $codes): Response
    {
        $user = auth('mes')->user();

        if (! $user) {
            return redirect()->guest(route('mes.login'));
        }

        $allowed = collect(explode(',', $codes))
            ->map(fn (string $code) => trim($code))
            ->filter()
            ->contains(fn (string $code) => $user->hasPermissionTo($code, 'mes'));

        if (! $allowed) {
            if ($request->expectsJson()) {
                abort(403, '您没有访问该功能的权限');
            }

            return redirect()->route('mes.dashboard')
                ->with('error', '该页面不属于您的岗位，如有需要请联系管理员。');
        }

        return $next($request);
    }
}
