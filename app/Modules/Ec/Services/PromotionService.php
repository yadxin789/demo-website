<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use Illuminate\Support\Facades\DB;

/**
 * 促销活动 / 优惠券 / 定价规则：规则 JSON 组装、建档、状态翻转与试算审计。
 * 唯一性、存在性校验留在控制器。
 */
class PromotionService
{
    public function db()
    {
        return DB::connection('ec');
    }

    /**
     * 建档促销活动，规则明细以 JSON 落库。
     */
    public function createPromotion(array $data): void
    {
        $rules = json_encode([
            'discount_amount' => (float) ($data['discount_amount'] ?? 0),
            'threshold' => (float) ($data['threshold'] ?? 0),
        ], JSON_UNESCAPED_UNICODE);

        $this->db()->table('promotions')->insert([
            'code' => $data['code'], 'name' => $data['name'], 'type' => $data['type'],
            'scope' => $data['scope'] ?? null, 'start_at' => $data['start_at'] ?? null, 'end_at' => $data['end_at'] ?? null,
            'priority' => $data['priority'] ?? 0, 'mutex_group' => $data['mutex_group'] ?? null,
            'status' => $data['status'], 'rules' => $rules, 'remark' => $data['remark'] ?? null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('promotion.create', $data['code'], ['type' => $data['type']]);
    }

    /**
     * 翻转活动启用状态，返回新状态。
     */
    public function togglePromotion(object $row): string
    {
        $status = $row->status === 'active' ? 'disabled' : 'active';
        $this->db()->table('promotions')->where('id', $row->id)->update(['status' => $status, 'updated_at' => now()]);
        EcAuditLogger::log('promotion.toggle', $row->code, ['status' => $status]);

        return $status;
    }

    /**
     * 建档优惠券，核销数初始为零。
     */
    public function createCoupon(array $data): void
    {
        $this->db()->table('coupons')->insert($data + [
            'used_qty' => 0, 'total_qty' => $data['total_qty'] ?? 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('coupon.create', $data['code'], ['type' => $data['type']]);
    }

    /**
     * 翻转优惠券启用状态，返回新状态。
     */
    public function toggleCoupon(object $row): string
    {
        $status = $row->status === 'active' ? 'disabled' : 'active';
        $this->db()->table('coupons')->where('id', $row->id)->update(['status' => $status, 'updated_at' => now()]);
        EcAuditLogger::log('coupon.toggle', $row->code, ['status' => $status]);

        return $status;
    }

    /**
     * 建档定价规则，条件与动作文本以 JSON 落库。
     */
    public function createPriceRule(array $data): void
    {
        $this->db()->table('price_rules')->insert([
            'code' => $data['code'], 'name' => $data['name'], 'target' => $data['target'],
            'condition' => json_encode(['text' => $data['condition'] ?? null], JSON_UNESCAPED_UNICODE),
            'action' => json_encode(['text' => $data['action'] ?? null], JSON_UNESCAPED_UNICODE),
            'priority' => $data['priority'] ?? 0, 'status' => $data['status'],
            'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('price_rule.create', $data['code'], ['target' => $data['target']]);
    }

    /**
     * 记录优惠试算结果审计。
     */
    public function recordTrial(int $orderId, array $result): void
    {
        EcAuditLogger::log('promotion.trial', (string) $orderId, ['discount' => $result['discount']]);
    }
}
