<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use App\Modules\Ec\Enums\ApprovalStatus;
use Illuminate\Support\Facades\DB;

/**
 * 审批流规则：实例创建、审批决策、结果回写关联业务单据。
 * 尚无业务状态字段的类型（价格变更/库存调整/财务差异）仅记录审计，待补业务状态后回写。
 */
class ApprovalService
{
    public function db()
    {
        return DB::connection('ec');
    }

    /**
     * 定义审批流程：节点名按逗号拆分为 JSON 列表落库。
     */
    public function createFlow(array $data): void
    {
        $nodes = array_filter(array_map('trim', explode(',', $data['node_names'])));
        $this->db()->table('approval_flows')->insert([
            'code' => $data['code'], 'name' => $data['name'], 'business_type' => $data['business_type'],
            'nodes' => json_encode($nodes, JSON_UNESCAPED_UNICODE), 'status' => 'active',
            'remark' => $data['remark'] ?? null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('approval.flow.create', $data['code'], ['business_type' => $data['business_type']]);
    }

    /**
     * 创建审批实例及首个待办节点，返回实例 id。
     *
     * @param  array{business_type:string, business_id?:?int, title:string, initiator_id?:?int}  $data
     */
    public function createInstance(array $data, ?int $userId): int
    {
        $code = 'AP-' . date('YmdHis') . '-' . random_int(100, 999);

        $this->db()->transaction(function () use ($data, $userId, $code) {
            $instanceId = $this->db()->table('approval_instances')->insertGetId([
                'tenant_id' => TenantContext::currentId(),
                'code' => $code, 'business_type' => $data['business_type'],
                'business_id' => $data['business_id'] ?? null,
                'title' => $data['title'], 'initiator_id' => $data['initiator_id'] ?? $userId,
                'status' => ApprovalStatus::SUBMITTED->value, 'current_node' => '第一审批节点', 'remark' => null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->db()->table('approval_nodes')->insert([
                'instance_id' => $instanceId, 'node_name' => '第一审批节点', 'approver_id' => null,
                'status' => 'pending', 'comment' => null, 'acted_at' => null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            EcAuditLogger::log('approval.instance.create', $code, ['business_type' => $data['business_type']]);
        });

        return (int) $this->db()->table('approval_instances')->where('code', $code)->value('id');
    }

    /**
     * 审批决策：更新待办节点、实例状态并回写业务单据。
     */
    public function decide(object $instance, string $decision, ?string $comment, ?int $userId): void
    {
        if (ApprovalStatus::isClosed($instance->status)) {
            return;
        }
        $status = $decision === 'approved' ? 'approved' : 'rejected';

        $node = $this->db()->table('approval_nodes')
            ->where('instance_id', $instance->id)->where('status', 'pending')->first();
        if ($node) {
            $this->db()->table('approval_nodes')->where('id', $node->id)->update([
                'status' => $status, 'approver_id' => $userId, 'comment' => $comment,
                'acted_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->db()->table('approval_instances')->where('id', $instance->id)->update([
            'status' => $status, 'current_node' => null, 'remark' => $comment, 'updated_at' => now(),
        ]);
        $this->writeBack($instance->business_type, $instance->business_id, $status);
        EcAuditLogger::log('approval.decide', $instance->code, ['decision' => $status]);
    }

    /**
     * 审批结果回写关联业务单据。
     */
    public function writeBack(string $businessType, ?int $businessId, string $status): void
    {
        if (! $businessId) {
            return;
        }
        $db = $this->db();
        $approved = $status === 'approved';

        switch ($businessType) {
            case 'purchase_request':
                $db->table('purchase_requests')->where('id', $businessId)->update([
                    'status' => $status, 'updated_at' => now(),
                ]);
                break;
            case 'aftersale':
                $db->table('after_sales')->where('id', $businessId)->update([
                    'status' => $approved ? 'approved' : 'rejected', 'updated_at' => now(),
                ]);
                break;
            case 'order_cancel':
                if ($approved) {
                    $db->table('platform_orders')->where('id', $businessId)->update([
                        'order_status' => 'cancelled', 'updated_at' => now(),
                    ]);
                }
                break;
            case 'product_publish':
                if ($approved) {
                    $db->table('products')->where('id', $businessId)->update([
                        'status' => 'listed', 'updated_at' => now(),
                    ]);
                }
                break;
            case 'price_change':
            case 'inventory_adjust':
            case 'finance_diff':
                EcAuditLogger::log('approval.writeback.pending', $businessType, [
                    'business_id' => $businessId, 'status' => $status,
                ]);
                break;
        }
    }
}
