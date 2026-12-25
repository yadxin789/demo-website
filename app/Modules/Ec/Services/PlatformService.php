<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use Illuminate\Support\Facades\DB;

/**
 * 平台档案与对接引导：按编码 upsert 演示配置，能力清单以 JSON 落库。
 */
class PlatformService
{
    public function db()
    {
        return DB::connection('ec');
    }

    /**
     * 按编码 upsert 平台引导配置；已存在则更新，否则建档。
     */
    public function upsertGuide(array $data): void
    {
        $payload = [
            'name' => $data['name'],
            'icon' => 'fa-store',
            'status' => 'active',
            'capabilities' => json_encode(['guide_url' => $data['guide_url'] ?? null, 'order' => true, 'product' => true, 'inventory' => true]),
            'sort' => 90,
            'remark' => $data['remark'] ?? null,
            'updated_at' => now(),
        ];

        $exists = $this->db()->table('platforms')->where('code', $data['code'])->first();
        if ($exists) {
            $this->db()->table('platforms')->where('id', $exists->id)->update($payload);
        } else {
            $this->db()->table('platforms')->insert($payload + ['code' => $data['code'], 'created_at' => now()]);
        }

        EcAuditLogger::log('platform.guide', $data['code'], ['name' => $data['name'], 'exists' => (bool) $exists]);
    }
}
