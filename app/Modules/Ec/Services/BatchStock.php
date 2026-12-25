<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use Illuminate\Support\Facades\DB;

/**
 * 批次库存台账：入库归到既有/新建批次，出库按 FEFO（最早效期优先）逐批扣减。
 * 演示级实现，仅维护 inventory_batches 数量；不做跨仓调拨与批次盘点。
 */
class BatchStock
{
    private function db()
    {
        return DB::connection('ec');
    }

    /**
     * 入库归批：返回批次与库位标识。
     *
     * @return array{batch_id: int, location_id: int|null}
     */
    public function applyInbound(int $skuId, int $warehouseId, int $qty, ?int $locationId = null): array
    {
        $db = $this->db();
        $batch = $db->table('inventory_batches')
            ->where('sku_id', $skuId)->where('warehouse_id', $warehouseId)->where('locked', false)
            ->orderBy('id')->first();

        if ($batch) {
            $db->table('inventory_batches')->where('id', $batch->id)->update([
                'qty' => $batch->qty + $qty, 'updated_at' => now(),
            ]);
            return ['batch_id' => (int) $batch->id, 'location_id' => $batch->location_id];
        }

        $locationId = $locationId ?? $db->table('warehouse_locations')
            ->where('warehouse_id', $warehouseId)->value('id');
        $batchId = $db->table('inventory_batches')->insertGetId([
            'sku_id' => $skuId, 'warehouse_id' => $warehouseId, 'location_id' => $locationId,
            'batch_no' => 'B-' . $skuId . '-' . date('YmdHis'), 'produced_at' => now(),
            'expire_at' => null, 'qty' => $qty, 'locked' => false, 'remark' => '入库自动建批',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['batch_id' => $batchId, 'location_id' => $locationId];
    }

    /**
     * 出库 FEFO 分配：返回逐批扣减片段。
     *
     * @return array<int, array{batch_id: int, location_id: int|null, qty: int}>
     */
    public function allocateOutbound(int $skuId, int $warehouseId, int $qty): array
    {
        $db = $this->db();
        $batches = $db->table('inventory_batches')
            ->where('sku_id', $skuId)->where('warehouse_id', $warehouseId)
            ->where('locked', false)->where('qty', '>', 0)
            ->orderByRaw('expire_at IS NULL ASC, expire_at ASC, id ASC')
            ->get();

        $remaining = $qty;
        $segments = [];
        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }
            $take = min($remaining, (int) $batch->qty);
            $db->table('inventory_batches')->where('id', $batch->id)->update([
                'qty' => $batch->qty - $take, 'updated_at' => now(),
            ]);
            $segments[] = ['batch_id' => (int) $batch->id, 'location_id' => $batch->location_id, 'qty' => $take];
            $remaining -= $take;
        }

        if ($remaining > 0) {
            abort(422, '批次库存不足，无法按 FEFO 出库');
        }

        return $segments;
    }
}
