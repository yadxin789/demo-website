<?php

declare(strict_types=1);

namespace App\Modules\Ec\Adapters\Local;

use App\Modules\Ec\Contracts\AuthorizationAdapter;

/**
 * 本地授权适配器：演示凭证校验/刷新/撤销；真实 OAuth 回调仅留形状。
 */
class LocalAuthorizationAdapter implements AuthorizationAdapter
{
    public function testAuthorization(): bool
    {
        return true;
    }

    public function refreshAccessToken(): bool
    {
        return true;
    }

    public function getAuthorizationUrl(array $params = []): string
    {
        return route('ec.platform.guides', ['driver' => 'local']);
    }

    public function handleAuthorizationCallback(array $params = []): array
    {
        return ['simulated' => true, 'state' => $params['state'] ?? null, 'message' => '演示环境不处理真实 OAuth 回调'];
    }

    public function revokeAuthorization(): bool
    {
        return true;
    }
}
