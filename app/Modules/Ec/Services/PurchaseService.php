<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use Illuminate\Support\Facades\DB;

/**
 * 采购域：供应商档案、采购申请、采购单与到货入库。校验与租户范围留在控制器。
 */
class PurchaseService
{
    public function db()
    {
        return DB::connection('ec');
    }

    /**
     * 建档供应商。
     */
    public function createSupplier(array $data): void
    {
        $this->db()->table('suppliers')->insert($data + [
            'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('supplier.create', $data['name'], ['code' => $data['code']]);
    }

    /**
     * 翻转供应商启用状态，返回新状态。
     */
    public function toggleSupplier(object $supplier): string
    {
        $status = $supplier->status === 'active' ? 'disabled' : 'active';
        $this->db()->table('suppliers')->where('id', $supplier->id)->update(['status' => $status, 'updated_at' => now()]);
        EcAuditLogger::log('supplier.toggle', $supplier->name, ['status' => $status]);

        return $status;
    }

    /**
     * 建档采购申请（草稿态），返回申请编码。
     */
    public function createRequest(array $data, int $userId): string
    {
        $code = 'PR-' . date('YmdHis') . '-' . random_int(100, 999);
        $this->db()->table('purchase_requests')->insert($data + [
            'code' => $code, 'status' => 'draft', 'requester_id' => $userId,
            'tenant_id' => TenantContext::currentId(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('purchase.request.create', $code, ['sku_id' => $data['sku_id'], 'qty' => $data['qty']]);

        return $code;
    }

    /**
     * 采购申请审批流转；提交时挂接审批实例，审批结果回写本单状态。
     */
    public function approveRequest(object $row, string $decision, int $userId): string
    {
        $status = match ($decision) {
            'submit' => 'submitted',
            'approved' => 'approved',
            'rejected' => 'rejected',
            default => abort(422, '非法审批动作'),
        };
        $this->db()->table('purchase_requests')->where('id', $row->id)->update([
            'status' => $status, 'updated_at' => now(),
        ]);
        if ($decision === 'submit') {
            $exists = TenantContext::scopeQuery(
                $this->db()->table('approval_instances'), 'approval_instances'
            )
                ->where('business_type', 'purchase_request')->where('business_id', $row->id)->exists();
            if (! $exists) {
                app(ApprovalService::class)->createInstance([
                    'business_type' => 'purchase_request',
                    'business_id' => $row->id,
                    'title' => '采购申请审批：' . $row->code,
                ], $userId);
            }
        }
        EcAuditLogger::log('purchase.request.approve', $row->code, ['decision' => $status]);

        return $status;
    }

    /**
     * 生成采购单与明细，关联申请转单；事务内完成。
     */
    public function createOrder(array $data, int $userId): void
    {
        $sku = $this->db()->table('product_skus')->where('id', $data['sku_id'])->firstOrFail();
        $code = 'PO-' . date('YmdHis') . '-' . random_int(100, 999);
        $subtotal = round((float) $data['qty'] * (float) $data['price'], 2);

        $db = $this->db();
        $db->transaction(function () use ($db, $data, $code, $subtotal, $sku, $userId) {
            $orderId = $db->table('purchase_orders')->insertGetId([
                'tenant_id' => TenantContext::currentId(),
                'code' => $code, 'supplier_id' => $data['supplier_id'],
                'request_id' => $data['request_id'] ?? null, 'warehouse_id' => $data['warehouse_id'],
                'status' => 'ordered', 'total_amount' => $subtotal, 'expected_at' => $data['expected_at'] ?? null,
                'operator_id' => $userId, 'remark' => $data['remark'] ?? null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $db->table('purchase_order_items')->insert([
                'purchase_order_id' => $orderId, 'sku_id' => $sku->id,
                'qty' => $data['qty'], 'price' => $data['price'], 'subtotal' => $subtotal,
            ]);
            if (! empty($data['request_id'])) {
                $db->table('purchase_requests')->where('id', $data['request_id'])->update(['status' => 'converted', 'updated_at' => now()]);
            }
            EcAuditLogger::log('purchase.order.create', $code, ['supplier_id' => $data['supplier_id'], 'amount' => $subtotal]);
        });
    }

    /**
     * 采购到货入库：生成入库单与到货单，库存流水联动；重复到货返回 false。
     */
    public function arriveOrder(object $order, int $userId): bool
    {
        if ($order->status === 'arrived') {
            return false;
        }

        $inventory = app(InventoryService::class);
        $remark = '采购到货 ' . $order->code;
        $db = $this->db();
        $db->transaction(function () use ($db, $order, $inventory, $userId, $remark) {
            $items = $db->table('purchase_order_items')->where('purchase_order_id', $order->id)->get();
            $docId = $inventory->createDocument('IN', 'inbound', (int) $order->warehouse_id, $remark, $userId);

            foreach ($items as $item) {
                $inventory->applyInboundLine((int) $item->sku_id, (int) $order->warehouse_id, (int) $item->qty, $docId, $remark);
            }

            $arrivalCode = 'AR-' . date('YmdHis') . '-' . random_int(100, 999);
            $db->table('purchase_arrivals')->insert([
                'tenant_id' => TenantContext::currentId(),
                'code' => $arrivalCode, 'purchase_order_id' => $order->id, 'warehouse_id' => $order->warehouse_id,
                'status' => 'completed', 'arrived_at' => now(), 'operator_id' => $userId,
                'remark' => '采购到货入库', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $db->table('purchase_orders')->where('id', $order->id)->update(['status' => 'arrived', 'updated_at' => now()]);
            EcAuditLogger::log('purchase.order.arrive', $order->code, ['items' => $items->count()]);
        });

        return true;
    }
}
