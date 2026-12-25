<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use Illuminate\Support\Facades\DB;

/**
 * 库位与批次台账：建档与审计。唯一性、存在性校验留在控制器。
 */
class BatchService
{
    public function db()
    {
        return DB::connection('ec');
    }

    /**
     * 建档库位。
     */
    public function createLocation(array $data): void
    {
        $this->db()->table('warehouse_locations')->insert($data + [
            'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('location.create', $data['code'], ['warehouse_id' => $data['warehouse_id']]);
    }

    /**
     * 登记批次台账，锁定标志默认 false。
     */
    public function createBatch(array $data): void
    {
        $this->db()->table('inventory_batches')->insert($data + [
            'locked' => (bool) ($data['locked'] ?? false),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('batch.create', $data['batch_no'], ['sku_id' => $data['sku_id'], 'qty' => $data['qty']]);
    }
}
