<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use App\Modules\Ec\Enums\AftersaleStatus;
use Illuminate\Support\Facades\DB;

/**
 * 售后单登记与处理规则：金额兜底、状态流转合法性、处理回写。
 */
class AftersaleService
{
    public function db()
    {
        return DB::connection('ec');
    }

    /**
     * 登记售后单，返回新售后单 id。
     *
     * @param  array{type:string, reason?:?string, evidence?:?string, amount?:?float}  $data
     */
    public function create(object $order, ?object $item, array $data): int
    {
        $amount = $data['amount'] ?? ($item->subtotal ?? $order->paid_amount ?? 0);
        $code = 'AS-' . date('YmdHis') . '-' . random_int(100, 999);

        $id = $this->db()->table('after_sales')->insertGetId([
            'tenant_id' => TenantContext::currentId(),
            'code' => $code, 'order_id' => $order->id, 'order_item_id' => $item?->id,
            'type' => $data['type'], 'reason' => $data['reason'] ?? null, 'evidence' => $data['evidence'] ?? null,
            'status' => AftersaleStatus::APPLIED->value, 'amount' => $amount, 'handler_id' => null,
            'handled_at' => null, 'return_tracking_no' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        if ($item) {
            $this->db()->table('order_items')->where('id', $item->id)->update([
                'aftersale_flag' => true, 'updated_at' => now(),
            ]);
        }
        EcAuditLogger::log('aftersale.create', $code, ['order_id' => $order->id, 'type' => $data['type']]);

        return $id;
    }

    /**
     * 处理售后单：通过 / 驳回 / 完成。
     * 退货退款（return）与换货（exchange）流转到完成时，按原订单明细回补库存；仅退款（refund）不回补。
     */
    public function process(object $aftersale, string $decision, ?string $returnTrackingNo, ?int $userId): void
    {
        $status = match ($decision) {
            'approved' => AftersaleStatus::APPROVED->value,
            'rejected' => AftersaleStatus::REJECTED->value,
            default => AftersaleStatus::COMPLETED->value,
        };
        if (! AftersaleStatus::canTransition($aftersale->status, $status)) {
            abort(422, '当前售后状态不可执行该操作');
        }

        $update = [
            'status' => $status, 'handler_id' => $userId,
            'handled_at' => now(), 'updated_at' => now(),
        ];
        if (! empty($returnTrackingNo)) {
            $update['return_tracking_no'] = $returnTrackingNo;
        }

        $this->db()->transaction(function () use ($aftersale, $status, $update, $userId, $decision) {
            $this->db()->table('after_sales')->where('id', $aftersale->id)->update($update);

            if ($status === AftersaleStatus::COMPLETED->value && in_array($aftersale->type, ['return', 'exchange'], true)) {
                $this->restockReturn($aftersale, $userId);
            }
            EcAuditLogger::log('aftersale.process', (string) $aftersale->id, ['status' => $status, 'decision' => $decision ?? null]);
        });
    }

    /**
     * 退货 / 换货回补库存：按原订单明细入库一行，写入库单据与流水。
     */
    private function restockReturn(object $aftersale, ?int $userId): void
    {
        if (! $aftersale->order_item_id) {
            return;
        }
        $item = $this->db()->table('order_items')->where('id', $aftersale->order_item_id)->first();
        if (! $item || ! $item->sku_id || (int) $item->quantity <= 0) {
            return;
        }

        $warehouseId = $this->resolveReturnWarehouse((int) $item->sku_id);
        $inventory = app(InventoryService::class);
        $docId = $inventory->createDocument('IN', 'inbound', $warehouseId, '售后退货入库：' . $aftersale->code, $userId);
        $inventory->applyInboundLine((int) $item->sku_id, $warehouseId, (int) $item->quantity, $docId, '售后退货入库');

        EcAuditLogger::log('aftersale.restock', $aftersale->code, [
            'sku_id' => (int) $item->sku_id, 'qty' => (int) $item->quantity, 'warehouse_id' => $warehouseId,
        ]);
    }

    /**
     * 回补仓库：优先该 SKU 已有台账的仓库，其次系统首个启用仓库。
     */
    private function resolveReturnWarehouse(int $skuId): int
    {
        $whId = $this->db()->table('inventories')->where('sku_id', $skuId)->value('warehouse_id');
        if ($whId) {
            return (int) $whId;
        }

        return (int) $this->db()->table('warehouses')->where('status', 'active')->orderBy('id')->value('id');
    }
}
