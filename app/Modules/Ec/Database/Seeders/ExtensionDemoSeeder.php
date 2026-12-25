<?php

declare(strict_types=1);

namespace App\Modules\Ec\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * P1 扩展域演示数据：币种汇率、采购、促销、批次库位、打包基础、审批流。
 * 幂等：各表已有数据则整体跳过；仅写 ec 连接。
 */
class ExtensionDemoSeeder extends Seeder
{
    public function run(): void
    {
        $original = DB::getDefaultConnection();
        DB::setDefaultConnection('ec');

        try {
            $db = DB::connection('ec');
            if ($db->table('currencies')->count() > 0) {
                return;
            }

            $db->transaction(function () use ($db) {
                $this->seedCurrencies($db);
                $this->seedSuppliersAndPurchase($db);
                $this->seedPromotions($db);
                $this->seedOrderDiscounts($db);
                $this->seedBatches($db);
                $this->seedPackingBase($db);
                $this->seedApprovals($db);
            });
        } finally {
            DB::setDefaultConnection($original);
        }
    }

    private function seedCurrencies($db): void
    {
        $db->table('currencies')->insert([
            ['code' => 'CNY', 'name' => '人民币', 'symbol' => '¥', 'decimal_places' => 2, 'is_base' => true, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'USD', 'name' => '美元', 'symbol' => '$', 'decimal_places' => 2, 'is_base' => false, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'EUR', 'name' => '欧元', 'symbol' => '€', 'decimal_places' => 2, 'is_base' => false, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $today = Carbon::today()->toDateString();
        $db->table('exchange_rates')->insert([
            ['base_code' => 'CNY', 'target_code' => 'USD', 'rate' => 0.1392, 'rate_date' => $today, 'source' => 'manual', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['base_code' => 'CNY', 'target_code' => 'EUR', 'rate' => 0.1287, 'rate_date' => $today, 'source' => 'manual', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['base_code' => 'USD', 'target_code' => 'CNY', 'rate' => 7.184, 'rate_date' => $today, 'source' => 'manual', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $db->table('platform_orders')->whereNull('currency')->update(['currency' => 'CNY', 'exchange_rate' => 1]);
        $db->table('platform_orders')->whereNull('local_amount')->update(['local_amount' => DB::raw('paid_amount')]);
        $db->table('order_items')->whereNull('currency')->update(['currency' => 'CNY']);
        $db->table('settlements')->whereNull('currency')->update(['currency' => 'CNY', 'local_amount' => DB::raw('payable_amount')]);
    }

    private function seedSuppliersAndPurchase($db): void
    {
        $supplierIds = [];
        $suppliers = [
            ['code' => 'SUP-01', 'name' => '深圳 demo 电子厂', 'contact' => '王采购', 'phone' => '13800001101', 'settlement_method' => '月结30天'],
            ['code' => 'SUP-02', 'name' => '东莞 demo 配件商行', 'contact' => '李供应', 'phone' => '13800001102', 'settlement_method' => '款到发货'],
        ];
        foreach ($suppliers as $s) {
            $supplierIds[] = $db->table('suppliers')->insertGetId($s + ['status' => 'active', 'remark' => '演示供应商', 'created_at' => now(), 'updated_at' => now()]);
        }

        $skuIds = $db->table('product_skus')->orderBy('id')->pluck('id')->all();
        $warehouseId = $db->table('warehouses')->value('id');
        if (empty($skuIds)) {
            return;
        }

        $requestId = $db->table('purchase_requests')->insertGetId([
            'code' => 'PR-DEMO-01', 'supplier_id' => $supplierIds[0], 'sku_id' => $skuIds[0], 'qty' => 50,
            'reason' => '安全库存补货', 'status' => 'approved', 'requester_id' => null,
            'remark' => '演示补货申请', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $db->table('purchase_requests')->insert([
            'code' => 'PR-DEMO-02', 'supplier_id' => $supplierIds[1] ?? null, 'sku_id' => $skuIds[1] ?? $skuIds[0], 'qty' => 30,
            'reason' => '热销款补货', 'status' => 'submitted', 'requester_id' => null,
            'remark' => '演示待审批申请', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $price = 12.5;
        $poId = $db->table('purchase_orders')->insertGetId([
            'code' => 'PO-DEMO-01', 'supplier_id' => $supplierIds[0], 'request_id' => $requestId, 'warehouse_id' => $warehouseId,
            'status' => 'ordered', 'total_amount' => 625, 'expected_at' => now()->addDays(7), 'operator_id' => null,
            'remark' => '演示在途采购单', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $db->table('purchase_order_items')->insert([
            'purchase_order_id' => $poId, 'sku_id' => $skuIds[0], 'qty' => 50, 'price' => $price, 'subtotal' => 625,
        ]);
    }

    private function seedPromotions($db): void
    {
        $db->table('promotions')->insert([
            ['code' => 'PROMO-618', 'name' => '618 满减活动', 'type' => 'full_reduction', 'scope' => '全站', 'start_at' => now()->subDays(3), 'end_at' => now()->addDays(10), 'priority' => 10, 'mutex_group' => 'main', 'status' => 'active', 'rules' => json_encode(['discount_amount' => 30, 'threshold' => 199]), 'remark' => '演示满减', 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'PROMO-FREE', 'name' => '包邮专场', 'type' => 'free_shipping', 'scope' => '指定类目', 'start_at' => now()->subDays(1), 'end_at' => now()->addDays(20), 'priority' => 5, 'mutex_group' => 'ship', 'status' => 'active', 'rules' => json_encode(['discount_amount' => 0, 'threshold' => 0]), 'remark' => '演示包邮', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $db->table('coupons')->insert([
            ['code' => 'CASH20', 'name' => '20 元无门槛券', 'type' => 'amount', 'value' => 20, 'threshold' => 0, 'start_at' => now()->subDays(3), 'end_at' => now()->addDays(15), 'total_qty' => 500, 'used_qty' => 36, 'status' => 'active', 'remark' => '演示券', 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'DISCOUNT95', 'name' => '95 折券', 'type' => 'discount', 'value' => 9.5, 'threshold' => 99, 'start_at' => now()->subDays(3), 'end_at' => now()->addDays(15), 'total_qty' => 300, 'used_qty' => 12, 'status' => 'active', 'remark' => '演示折扣券', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $db->table('price_rules')->insert([
            ['code' => 'RULE-BRAND-A', 'name' => '品牌 A 会员价', 'target' => 'brand', 'condition' => json_encode(['text' => '指定品牌']), 'action' => json_encode(['text' => '会员价 9 折']), 'priority' => 1, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    /**
     * 为已有优惠金额的演示订单回填一条活动优惠明细（幂等：已存在明细的订单跳过）。
     */
    private function seedOrderDiscounts($db): void
    {
        $orders = $db->table('platform_orders')->where('discount', '>', 0)->get();
        foreach ($orders as $order) {
            $exists = $db->table('order_discounts')->where('order_id', $order->id)->exists();
            if ($exists) {
                continue;
            }
            $db->table('order_discounts')->insert([
                'order_id' => $order->id, 'source_type' => 'promotion', 'source_id' => null,
                'source_name' => '满减活动', 'discount_amount' => $order->discount,
                'detail' => json_encode(['rule' => '订单满减', 'basis' => '活动满减'], JSON_UNESCAPED_UNICODE),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function seedBatches($db): void
    {
        $warehouseId = $db->table('warehouses')->value('id');
        $skuIds = $db->table('product_skus')->orderBy('id')->pluck('id')->all();
        if (empty($skuIds)) {
            return;
        }
        $locId = $db->table('warehouse_locations')->insertGetId([
            'code' => 'A-01-01', 'warehouse_id' => $warehouseId, 'aisle' => 'A', 'shelf' => '01', 'layer' => '01',
            'capacity' => 500, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $db->table('warehouse_locations')->insert([
            'code' => 'B-02-03', 'warehouse_id' => $warehouseId, 'aisle' => 'B', 'shelf' => '02', 'layer' => '03',
            'capacity' => 300, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $db->table('inventory_batches')->insert([
            ['sku_id' => $skuIds[0], 'warehouse_id' => $warehouseId, 'location_id' => $locId, 'batch_no' => 'B20260101-01', 'produced_at' => now()->subDays(30), 'expire_at' => now()->addYear(), 'qty' => 80, 'locked' => false, 'remark' => '演示批次', 'created_at' => now(), 'updated_at' => now()],
            ['sku_id' => $skuIds[1] ?? $skuIds[0], 'warehouse_id' => $warehouseId, 'location_id' => null, 'batch_no' => 'B20260101-02', 'produced_at' => now()->subDays(60), 'expire_at' => now()->addMonths(6), 'qty' => 40, 'locked' => false, 'remark' => '临期演示', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    private function seedPackingBase($db): void
    {
        $db->table('express_companies')->insert([
            ['code' => 'SF', 'name' => '顺丰速运', 'tracking_url' => 'https://www.sf-express.com/', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'YT', 'name' => '圆通速递', 'tracking_url' => 'https://www.yto.net.cn/', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    private function seedApprovals($db): void
    {
        $db->table('approval_flows')->insert([
            ['code' => 'FLOW-PR', 'name' => '采购申请审批', 'business_type' => 'purchase_request', 'nodes' => json_encode(['仓储主管', '运营主管']), 'status' => 'active', 'remark' => '演示流程', 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'FLOW-PRICE', 'name' => '价格变更审批', 'business_type' => 'price_change', 'nodes' => json_encode(['商品专员', '运营主管']), 'status' => 'active', 'remark' => '演示流程', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $pendingId = $db->table('approval_instances')->insertGetId([
            'code' => 'AP-DEMO-01', 'business_type' => 'purchase_request', 'business_id' => null, 'title' => '采购 50 件演示商品申请',
            'initiator_id' => null, 'status' => 'submitted', 'current_node' => '第一审批节点', 'remark' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $db->table('approval_nodes')->insert([
            'instance_id' => $pendingId, 'node_name' => '第一审批节点', 'approver_id' => null, 'status' => 'pending',
            'comment' => null, 'acted_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $doneId = $db->table('approval_instances')->insertGetId([
            'code' => 'AP-DEMO-02', 'business_type' => 'price_change', 'business_id' => null, 'title' => '演示商品价格调整',
            'initiator_id' => null, 'status' => 'approved', 'current_node' => null, 'remark' => '同意调价',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $db->table('approval_nodes')->insert([
            'instance_id' => $doneId, 'node_name' => '第一审批节点', 'approver_id' => null, 'status' => 'approved',
            'comment' => '同意调价', 'acted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
