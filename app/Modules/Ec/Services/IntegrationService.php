<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use Illuminate\Support\Facades\DB;

/**
 * 数据同步：本地模拟手动同步任务记录与审计，不访问外部平台。
 */
class IntegrationService
{
    public function db()
    {
        return DB::connection('ec');
    }

    /**
     * 记录一条本地模拟同步任务并留痕。
     */
    public function recordSync(int $shopId, string $object): void
    {
        $this->db()->table('sync_tasks')->insert([
            'shop_id' => $shopId, 'object_type' => $object, 'trigger' => 'manual', 'status' => 'success',
            'duration_ms' => random_int(80, 400), 'message' => '本地模拟同步完成，未访问外部平台',
            'started_at' => now(), 'finished_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('integration.sync', (string) $shopId, ['object_type' => $object]);
    }
}
