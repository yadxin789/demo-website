<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use Illuminate\Support\Facades\DB;

/**
 * 履约打包台：拣货任务、复核、包裹与快递建档、发货回写。校验与租户范围留在控制器。
 */
class PackingService
{
    public function db()
    {
        return DB::connection('ec');
    }

    /**
     * 为订单生成拣货任务并展开明细；订单已存在任务时返回 null。
     */
    public function createPicking(object $orderRow, ?int $warehouseId, int $userId): ?int
    {
        $existing = $this->db()->table('picking_tasks')->where('order_id', $orderRow->id)->first();
        if ($existing) {
            return null;
        }

        $items = $this->db()->table('order_items')->where('order_id', $orderRow->id)->get();
        $code = 'PK-' . date('YmdHis') . '-' . random_int(100, 999);
        $warehouseId = $warehouseId ?: (int) $this->db()->table('warehouses')->value('id');

        $taskId = $this->db()->table('picking_tasks')->insertGetId([
            'tenant_id' => TenantContext::currentId(),
            'code' => $code, 'order_id' => $orderRow->id,
            'warehouse_id' => $warehouseId,
            'status' => 'pending', 'operator_id' => $userId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ($items as $item) {
            if ($item->sku_id) {
                $this->db()->table('picking_items')->insert([
                    'picking_task_id' => $taskId, 'order_item_id' => $item->id,
                    'sku_id' => $item->sku_id, 'qty' => $item->quantity, 'collected_qty' => 0,
                ]);
            }
        }
        EcAuditLogger::log('picking.create', $code, ['order_id' => $orderRow->id]);

        return $taskId;
    }

    /**
     * 拣货完成：明细按拣货数收齐，任务进入复核；无复核单时补建一条待复核。
     */
    public function donePicking(object $task, int $userId): void
    {
        $this->db()->table('picking_items')->where('picking_task_id', $task->id)
            ->update(['collected_qty' => $this->db()->raw('qty')]);
        $this->db()->table('picking_tasks')->where('id', $task->id)
            ->update(['status' => 'collected', 'operator_id' => $userId, 'updated_at' => now()]);

        $review = $this->db()->table('review_tasks')->where('picking_task_id', $task->id)->first();
        if (! $review) {
            $this->db()->table('review_tasks')->insert([
                'picking_task_id' => $task->id, 'status' => 'pending', 'reviewer_id' => null,
                'remark' => null, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        EcAuditLogger::log('picking.done', $task->code, ['task_id' => $task->id]);
    }

    /**
     * 复核决策：通过或标记数量差异。
     */
    public function reviewPicking(object $task, string $decision, int $userId): void
    {
        $status = $decision === 'passed' ? 'passed' : 'mismatch';
        $this->db()->table('review_tasks')->where('picking_task_id', $task->id)->update([
            'status' => $status, 'reviewer_id' => $userId,
            'remark' => $decision === 'passed' ? '复核通过' : '数量差异，待处理', 'updated_at' => now(),
        ]);
        EcAuditLogger::log('packing.review', $task->code, ['decision' => $status]);
    }

    /**
     * 生成包裹及明细。
     */
    public function createPackage(array $data): void
    {
        $code = 'PKG-' . date('YmdHis') . '-' . random_int(100, 999);
        $packageId = $this->db()->table('packages')->insertGetId([
            'tenant_id' => TenantContext::currentId(),
            'code' => $code, 'order_id' => $data['order_id'],
            'express_company_id' => null, 'weight' => $data['weight'] ?? null,
            'status' => 'packed', 'remark' => $data['remark'] ?? null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->db()->table('package_items')->insert([
            'package_id' => $packageId, 'sku_id' => $data['sku_id'], 'qty' => $data['qty'],
        ]);
        EcAuditLogger::log('package.create', $code, ['order_id' => $data['order_id']]);
    }

    /**
     * 包裹交接发货：登记物流单号，履约状态回写订单。
     */
    public function shipPackage(object $package, array $data): void
    {
        $this->db()->table('packages')->where('id', $package->id)->update([
            'express_company_id' => $data['express_company_id'], 'tracking_no' => $data['tracking_no'],
            'status' => 'shipped', 'updated_at' => now(),
        ]);
        $this->db()->table('platform_orders')->where('id', $package->order_id)->update([
            'order_status' => 'shipped', 'shipped_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('package.ship', $package->code, ['tracking_no' => $data['tracking_no']]);
    }

    /**
     * 建档物流公司。
     */
    public function createExpress(array $data): void
    {
        $this->db()->table('express_companies')->insert($data + [
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('express.create', $data['code'], ['name' => $data['name']]);
    }
}
