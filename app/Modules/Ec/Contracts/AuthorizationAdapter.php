<?php

declare(strict_types=1);

namespace App\Modules\Ec\Contracts;

interface AuthorizationAdapter
{
    /** 校验当前凭证是否可用（本地演示恒为真，写校验记录）。 */
    public function testAuthorization(): bool;

    /** 刷新访问令牌（本地演示延长过期时间并写刷新日志）。 */
    public function refreshAccessToken(): bool;

    /** 授权跳转地址（预留真实 OAuth；演示返回占位说明）。 */
    public function getAuthorizationUrl(array $params = []): string;

    /** 授权回调处理（预留；演示不接外网）。 */
    public function handleAuthorizationCallback(array $params = []): array;

    /** 撤销授权。 */
    public function revokeAuthorization(): bool;
}
