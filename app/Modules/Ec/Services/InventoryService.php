<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use Illuminate\Support\Facades\DB;

/**
 * 库存台账规则：入/出库单行台账、批次分配、流水与 SKU 可用库存联动的单点实现。
 * 演示级，事务由调用方在控制器/上层 Service 包裹；本类只做单表原子写入与校验。
 */
class InventoryService
{
    public function db()
    {
        return DB::connection('ec');
    }

    /**
     * 创建一张库存单据，返回单据 id。
     *
     * @param  string  $prefix  单号前缀（IN/OUT/ADJ）
     * @param  string  $type    inbound / outbound / adjust
     */
    public function createDocument(string $prefix, string $type, int $warehouseId, ?string $remark, ?int $operatorId): int
    {
        $docCode = $prefix . '-' . date('YmdHis') . '-' . random_int(100, 999);

        return $this->db()->table('inventory_documents')->insertGetId([
            'tenant_id' => TenantContext::currentId(),
            'code' => $docCode, 'type' => $type, 'warehouse_id' => $warehouseId,
            'status' => 'completed', 'remark' => $remark, 'operator_id' => $operatorId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * 入库一行：增加可用库存、归批、写流水、SK 累计库存。
     */
    public function applyInboundLine(int $skuId, int $warehouseId, int $qty, int $docId, ?string $remark): void
    {
        $db = $this->db();
        $batchStock = app(BatchStock::class);

        $inventory = $db->table('inventories')
            ->where('sku_id', $skuId)->where('warehouse_id', $warehouseId)->first();
        $newAvailable = (int) ($inventory->available_qty ?? 0) + $qty;

        $this->upsertInventory($inventory, $skuId, $warehouseId, $newAvailable, $inventory ? (int) $inventory->reserved_qty : 0);

        $batch = $batchStock->applyInbound($skuId, $warehouseId, $qty);
        $db->table('inventory_flows')->insert([
            'document_id' => $docId, 'sku_id' => $skuId, 'warehouse_id' => $warehouseId,
            'batch_id' => $batch['batch_id'], 'location_id' => $batch['location_id'],
            'quantity' => $qty, 'balance' => $newAvailable, 'remark' => $remark, 'created_at' => now(),
        ]);
        $db->table('product_skus')->where('id', $skuId)->increment('stock_qty', $qty);
    }

    /**
     * 出库一行：校验可用、扣减可用（可选扣减预留）、FEFO 分段写流水、SKU 扣减库存。
     *
     * @param  array<string, mixed>  $options  reduceReserved: 是否同步扣减预留；markReservedShipped: 是否把预留置已发货；fallbackNoBatch: 无批次时按单行出库。
     */
    public function applyOutboundLine(int $skuId, int $warehouseId, int $qty, int $docId, ?string $remark, array $options = []): int
    {
        $db = $this->db();
        $batchStock = app(BatchStock::class);
        $reduceReserved = $options['reduceReserved'] ?? false;
        $markReservedShipped = $options['markReservedShipped'] ?? false;
        $orderId = $options['order_id'] ?? null;
        $fallbackNoBatch = $options['fallbackNoBatch'] ?? false;

        $inventory = $db->table('inventories')
            ->where('sku_id', $skuId)->where('warehouse_id', $warehouseId)->first();
        $available = (int) ($inventory->available_qty ?? 0);
        if ($available < $qty) {
            abort(422, '可用库存不足，无法出库');
        }
        $newAvailable = $available - $qty;
        $newReserved = $reduceReserved
            ? max(0, (int) ($inventory->reserved_qty ?? 0) - $qty)
            : (int) ($inventory->reserved_qty ?? 0);

        $this->upsertInventory($inventory, $skuId, $warehouseId, $newAvailable, $newReserved);

        $hasBatches = $db->table('inventory_batches')
            ->where('sku_id', $skuId)->where('warehouse_id', $warehouseId)
            ->where('qty', '>', 0)->exists();
        $segments = $hasBatches
            ? $batchStock->allocateOutbound($skuId, $warehouseId, $qty)
            : [];
        if (empty($segments) && $fallbackNoBatch) {
            $segments = [['batch_id' => null, 'location_id' => null, 'qty' => $qty]];
        }
        foreach ($segments as $segment) {
            $db->table('inventory_flows')->insert([
                'document_id' => $docId, 'sku_id' => $skuId, 'warehouse_id' => $warehouseId,
                'batch_id' => $segment['batch_id'], 'location_id' => $segment['location_id'],
                'quantity' => -$segment['qty'], 'balance' => $newAvailable, 'remark' => $remark, 'created_at' => now(),
            ]);
        }

        if ($markReservedShipped) {
            $reservations = $db->table('inventory_reservations')
                ->where('sku_id', $skuId)
                ->where('status', 'reserved');
            if ($orderId !== null) {
                $reservations->where('order_id', $orderId);
            }
            $reservations->update(['status' => 'shipped', 'released_at' => now(), 'updated_at' => now()]);
        }
        $db->table('product_skus')->where('id', $skuId)->decrement('stock_qty', $qty);

        return $newAvailable;
    }

    /**
     * 库存调整（不增扣预留、不动批次）：仅改可用可用量并写流水。
     */
    public function applyAdjustLine(int $skuId, int $warehouseId, int $delta, int $docId, ?string $remark): void
    {
        $db = $this->db();
        $inventory = $db->table('inventories')
            ->where('sku_id', $skuId)->where('warehouse_id', $warehouseId)->first();
        $available = (int) ($inventory->available_qty ?? 0);
        $newAvailable = $available + $delta;
        if ($newAvailable < 0) {
            abort(422, '调整后库存不可为负');
        }
        $this->upsertInventory($inventory, $skuId, $warehouseId, $newAvailable, $inventory ? (int) $inventory->reserved_qty : 0);

        $db->table('inventory_flows')->insert([
            'document_id' => $docId, 'sku_id' => $skuId, 'warehouse_id' => $warehouseId,
            'quantity' => $delta, 'balance' => $newAvailable, 'remark' => $remark, 'created_at' => now(),
        ]);
    }

    /**
     * 释放指定订单的预留库存。
     */
    public function releaseReservations(int $orderId): void
    {
        $this->db()->table('inventory_reservations')->where('order_id', $orderId)
            ->where('status', 'reserved')
            ->update(['status' => 'released', 'released_at' => now(), 'updated_at' => now()]);
    }

    /**
     * 库存调整/出入库单据：事务内建单、逐行入账并留痕，返回单据 id。
     *
     * @param  array<string, mixed>  $data  含 warehouse_id/type/remark/items
     */
    public function adjustStock(array $data, int $userId): int
    {
        $db = $this->db();
        $docId = 0;
        $db->transaction(function () use ($db, $data, $userId, &$docId) {
            $prefix = $data['type'] === 'inbound' ? 'IN' : ($data['type'] === 'outbound' ? 'OUT' : 'ADJ');
            $docId = $this->createDocument($prefix, $data['type'], (int) $data['warehouse_id'], $data['remark'], $userId);

            foreach ($data['items'] as $line) {
                $skuId = (int) $line['sku_id'];
                $qty = (int) $line['quantity'];
                if ($data['type'] === 'inbound') {
                    $this->applyInboundLine($skuId, (int) $data['warehouse_id'], $qty, $docId, $data['remark']);
                } elseif ($data['type'] === 'outbound') {
                    $this->applyOutboundLine($skuId, (int) $data['warehouse_id'], $qty, $docId, $data['remark'], [
                        'reduceReserved' => false,
                    ]);
                } else {
                    $this->applyAdjustLine($skuId, (int) $data['warehouse_id'], 0, $docId, $data['remark']);
                }
            }

            EcAuditLogger::log('inventory.adjust', (string) $docId, ['type' => $data['type'], 'lines' => count($data['items'])]);
        });

        return $docId;
    }

    /**
     * 建档仓库。
     */
    public function createWarehouse(array $data): void
    {
        $this->db()->table('warehouses')->insert($data + ['created_at' => now(), 'updated_at' => now()]);
        EcAuditLogger::log('warehouse.create', $data['name'], ['code' => $data['code']]);
    }

    /**
     * 更新仓库资料。
     */
    public function updateWarehouse(object $warehouse, array $data): void
    {
        $this->db()->table('warehouses')->where('id', $warehouse->id)->update($data + ['updated_at' => now()]);
        EcAuditLogger::log('warehouse.update', $warehouse->name, ['code' => $data['code']]);
    }

    private function upsertInventory($inventory, int $skuId, int $warehouseId, int $available, int $reserved): void
    {
        $db = $this->db();
        if ($inventory) {
            $db->table('inventories')->where('id', $inventory->id)->update([
                'available_qty' => $available, 'reserved_qty' => $reserved,
                'last_changed_at' => now(), 'updated_at' => now(),
            ]);
        } else {
            $db->table('inventories')->insert([
                'sku_id' => $skuId, 'warehouse_id' => $warehouseId,
                'available_qty' => $available, 'reserved_qty' => $reserved,
                'in_transit_qty' => 0, 'safety_min' => 10, 'safety_max' => 100,
                'last_changed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
