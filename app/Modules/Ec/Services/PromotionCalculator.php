<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use Illuminate\Support\Facades\DB;

/**
 * 本地优惠试算规则引擎（演示级）。
 *
 * 仅按本地活动 / 优惠券 / 定价规则做口径可解释的试算，不接外部营销平台；
 * 命中结果写入 `order_discounts` 明细，并回写订单主表 discount / paid_amount。
 */
class PromotionCalculator
{
    private function db()
    {
        return DB::connection('ec');
    }

    /**
     * 试算订单优惠（不落库）。
     *
     * @return array{subtotal: float, discount: float, paid_amount: float, lines: array<int, array<string, mixed>>}
     */
    public function calculate(int $orderId): array
    {
        $order = $this->db()->table('platform_orders')->where('id', $orderId)->firstOrFail();
        $items = $this->db()->table('order_items')->where('order_id', $orderId)->get();
        $subtotal = (float) $items->sum('subtotal');
        $lines = [];

        // 促销活动：满减
        $promotions = $this->db()->table('promotions')->where('status', 'active')->orderBy('priority', 'desc')->get();
        foreach ($promotions as $promo) {
            $rules = $promo->rules ? json_decode($promo->rules, true) : [];
            $threshold = (float) ($rules['threshold'] ?? 0);
            $discountAmount = (float) ($rules['discount_amount'] ?? 0);
            if ($promo->type === 'full_reduction' && $subtotal >= $threshold && $discountAmount > 0) {
                $discount = min($discountAmount, $subtotal);
                $lines[] = [
                    'source_type' => 'promotion', 'source_id' => $promo->id, 'source_name' => $promo->name,
                    'discount_amount' => round($discount, 2),
                    'detail' => ['rule' => "满 {$threshold} 减 {$discountAmount}", 'basis' => '活动满减'],
                ];
            }
        }

        // 优惠券：面额 / 折扣券（每单取一张可用券）
        $coupon = $this->db()->table('coupons')->where('status', 'active')
            ->where(function ($q) {
                $q->whereNull('start_at')->orWhere('start_at', '<=', now());
            })->where(function ($q) {
                $q->whereNull('end_at')->orWhere('end_at', '>=', now());
            })->first();
        if ($coupon) {
            $threshold = (float) $coupon->threshold;
            if ($subtotal >= $threshold) {
                $discount = $coupon->type === 'discount'
                    ? round($subtotal * (1 - (float) $coupon->value / 10), 2)
                    : min((float) $coupon->value, $subtotal);
                if ($discount > 0) {
                    $lines[] = [
                        'source_type' => 'coupon', 'source_id' => $coupon->id, 'source_name' => $coupon->name,
                        'discount_amount' => round($discount, 2),
                        'detail' => ['rule' => $coupon->type === 'discount' ? "{$coupon->value} 折券" : "面额 {$coupon->value}", 'basis' => '优惠券'],
                    ];
                }
            }
        }

        // 定价规则：解析“X 折”文案，其余规则仅作展示，不产生金额
        $rules = $this->db()->table('price_rules')->where('status', 'active')->orderBy('priority')->get();
        foreach ($rules as $rule) {
            $action = $rule->action ? json_decode($rule->action, true) : [];
            $text = (string) ($action['text'] ?? '');
            if (preg_match('/(\d+(?:\.\d+)?)\s*折/', $text, $m)) {
                $percent = (float) $m[1];
                $discount = round($subtotal * (1 - $percent / 10), 2);
                if ($discount > 0) {
                    $lines[] = [
                        'source_type' => 'price_rule', 'source_id' => $rule->id, 'source_name' => $rule->name,
                        'discount_amount' => $discount,
                        'detail' => ['rule' => $text, 'basis' => '定价规则'],
                    ];
                }
            }
        }

        $discount = min((float) array_sum(array_column($lines, 'discount_amount')), $subtotal);
        $shipping = (float) ($order->shipping_fee ?? 0);
        $paidAmount = round(max(0, $subtotal - $discount + $shipping), 2);

        return [
            'subtotal' => round($subtotal, 2),
            'discount' => $discount,
            'paid_amount' => $paidAmount,
            'lines' => $lines,
        ];
    }

    /**
     * 试算并落库优惠明细，回写订单金额。
     *
     * @return array{subtotal: float, discount: float, paid_amount: float, lines: array}
     */
    public function apply(int $orderId): array
    {
        $result = $this->calculate($orderId);
        $db = $this->db();

        $db->table('order_discounts')->where('order_id', $orderId)->delete();
        foreach ($result['lines'] as $line) {
            $db->table('order_discounts')->insert([
                'order_id' => $orderId,
                'source_type' => $line['source_type'],
                'source_id' => $line['source_id'],
                'source_name' => $line['source_name'],
                'discount_amount' => $line['discount_amount'],
                'detail' => json_encode($line['detail'], JSON_UNESCAPED_UNICODE),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $db->table('platform_orders')->where('id', $orderId)->update([
            'discount' => $result['discount'],
            'paid_amount' => $result['paid_amount'],
            'updated_at' => now(),
        ]);

        return $result;
    }
}
