<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use Illuminate\Support\Facades\DB;

/**
 * 店铺档案与凭证规则：建档时初始化脱敏凭证，档案更新、关闭店铺，凭证变更与店铺授权状态联动。
 * 唯一性与存在性校验留在控制器；本类只承载写规则与一致性维护。
 */
class ShopService
{
    public function db()
    {
        return DB::connection('ec');
    }

    /**
     * 建档店铺并初始化脱敏凭证，返回店铺 id。
     */
    public function createShop(array $data, int $tenantId): int
    {
        $id = $this->db()->table('shops')->insertGetId($data + [
            'nickname' => $data['name'],
            'tenant_id' => $tenantId,
            'last_synced_at' => now(),
            'settings' => json_encode(['currency' => 'CNY']),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->db()->table('shop_credentials')->insert([
            'shop_id' => $id, 'credential_type' => 'api_token',
            'app_key_masked' => 'AK****' . substr($data['code'], -2),
            'token_masked' => 'TOK****' . substr($data['code'], -2),
            'expires_at' => now()->addMonth(), 'auth_status' => $data['auth_status'],
            'last_verified_at' => now(), 'remark' => '本地演示脱敏凭证，不发起真实授权',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('shop.create', $data['name'], ['code' => $data['code']]);

        return $id;
    }

    /**
     * 更新店铺档案。
     */
    public function updateShop(object $shop, array $data): void
    {
        $this->db()->table('shops')->where('id', $shop->id)->update($data + ['updated_at' => now()]);
        EcAuditLogger::log('shop.update', $shop->name, ['code' => $shop->code]);
    }

    /**
     * 关闭店铺。
     */
    public function closeShop(object $shop): void
    {
        $this->db()->table('shops')->where('id', $shop->id)->update([
            'status' => 'closed', 'updated_at' => now(),
        ]);
        EcAuditLogger::log('shop.close', $shop->name, ['code' => $shop->code]);
    }

    /**
     * 更新凭证并把授权状态同步回店铺档案。
     */
    public function updateCredential(object $credential, object $shop, array $data): void
    {
        $payload = [
            'auth_status' => $data['auth_status'],
            'expires_at' => $data['expires_at'] ?? null,
            'remark' => $data['remark'] ?? null,
            'updated_at' => now(),
        ];
        if (! empty($data['app_key'])) {
            $payload['app_key_masked'] = 'AK****' . substr($data['app_key'], -2);
        }
        if (! empty($data['token'])) {
            $payload['token_masked'] = 'TOK****' . substr($data['token'], -2);
        }
        if ($data['auth_status'] === 'authorized') {
            $payload['last_verified_at'] = now();
        }

        $this->db()->table('shop_credentials')->where('id', $credential->id)->update($payload);
        $this->db()->table('shops')->where('id', $shop->id)->update([
            'auth_status' => $data['auth_status'], 'updated_at' => now(),
        ]);
        EcAuditLogger::log('shop.credential.update', $shop->name, [
            'credential_id' => $credential->id, 'auth_status' => $data['auth_status'],
        ]);
    }
}
