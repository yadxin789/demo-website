<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use App\Modules\Ec\Services\Platform\PlatformGateway;
use Illuminate\Support\Facades\DB;

/**
 * 平台对接账号：授权校验、令牌刷新、撤销与状态映射维护。
 * 本地模拟适配器经 PlatformGateway 调用，不发起外网请求。
 */
class ConnectorService
{
    public function db()
    {
        return DB::connection('ec');
    }

    public function __construct(private readonly PlatformGateway $gateway)
    {
    }

    /**
     * 校验授权（本地模拟），更新最近校验时间，返回适配器结果。
     */
    public function testAccount(object $account): array
    {
        $result = $this->gateway->call('authorization', 'testAuthorization', [], [
            'platform_id' => $account->platform_id, 'shop_id' => $account->shop_id, 'direction' => 'pull',
        ]);

        $this->db()->table('platform_accounts')->where('id', $account->id)->update([
            'last_verified_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('connector.test', $account->account_name, ['ok' => $result['ok']]);

        return $result;
    }

    /**
     * 刷新访问令牌（本地模拟延长一个月），写刷新日志，返回适配器结果。
     */
    public function refreshAccount(object $account): array
    {
        $previous = $account->expires_at;
        $result = $this->gateway->call('authorization', 'refreshAccessToken', [], [
            'platform_id' => $account->platform_id, 'shop_id' => $account->shop_id, 'direction' => 'push',
        ]);

        $newExpires = now()->addMonth();
        $this->db()->table('platform_accounts')->where('id', $account->id)->update([
            'expires_at' => $newExpires, 'auth_status' => 'authorized', 'updated_at' => now(),
        ]);
        $this->db()->table('token_refresh_logs')->insert([
            'account_id' => $account->id, 'result' => $result['ok'] ? 'success' : 'failed',
            'previous_expires_at' => $previous, 'new_expires_at' => $newExpires,
            'message' => $result['ok'] ? '本地模拟令牌已刷新' : ($result['error'] ?? '刷新失败'),
            'created_at' => now(),
        ]);
        EcAuditLogger::log('connector.refresh', $account->account_name, ['ok' => $result['ok']]);

        return $result;
    }

    /**
     * 撤销授权。
     */
    public function revokeAccount(object $account): void
    {
        $this->db()->table('platform_accounts')->where('id', $account->id)->update([
            'auth_status' => 'revoked', 'last_verified_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('connector.revoke', $account->account_name);
    }

    /**
     * 更新平台状态映射。
     */
    public function updateMapping(int $id, array $data): void
    {
        $this->db()->table('platform_status_mappings')->where('id', $id)->update([
            'ec_status' => $data['ec_status'], 'remark' => $data['remark'] ?? null, 'updated_at' => now(),
        ]);
        EcAuditLogger::log('connector.mapping', (string) $id, $data);
    }
}
