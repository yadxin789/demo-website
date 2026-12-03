<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Middleware;

use App\Modules\Mes\Models\IntegrationApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 对外 REST 的 Bearer Token 鉴权。
 *
 * 只比对 SHA-256 摘要，数据库不保存明文；abilities 用 read / write / iot 三个权限域，
 * 也兼容 *（全部）。鉴权通过后把 token 挂到 request attribute，控制器可记录调用方。
 */
class AuthenticateIntegration
{
    public function handle(Request $request, Closure $next, string $ability = 'read'): Response
    {
        $bearer = $request->bearerToken();

        if ($bearer === null || $bearer === '') {
            return $this->deny('缺少 Bearer Token。', 'missing_token');
        }

        $token = IntegrationApiToken::query()
            ->where('token_hash', hash('sha256', $bearer))
            ->where('active', true)
            ->first();

        if ($token === null) {
            return $this->deny('Token 无效或已撤销。', 'invalid_token');
        }

        if ($token->isExpired()) {
            return $this->deny('Token 已过期。', 'token_expired');
        }

        if (! $token->hasAbility($ability)) {
            return $this->deny('Token 没有该接口权限（需要 '.$ability.'）。', 'ability_denied');
        }

        $token->forceFill(['last_used_at' => now()])->saveQuietly();
        $request->attributes->set('integration_token', $token);

        return $next($request);
    }

    private function deny(string $message, string $code): Response
    {
        $status = $code === 'ability_denied' ? 403 : 401;

        return response()->json([
            'ok' => false,
            'error' => ['code' => $code, 'message' => $message],
        ], $status);
    }
}
