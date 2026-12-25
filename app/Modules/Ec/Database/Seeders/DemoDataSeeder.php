<?php

declare(strict_types=1);

namespace App\Modules\Ec\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DemoDataSeeder extends Seeder
{
    private array $platforms = [];
    private array $shops = [];
    private array $warehouses = [];
    private array $groups = [];
    private array $brands = [];
    private array $categories = [];
    private array $skus = [];
    private array $productIds = [];

    public function run(): void
    {
        $original = DB::getDefaultConnection();
        DB::setDefaultConnection('ec');

        try {
            if (DB::connection('ec')->table('products')->count() > 0) {
                return;
            }

            DB::connection('ec')->transaction(function () {
                $this->seedMaster();
                $this->seedCatalog();
                $this->seedProductImages();
                $this->seedOrders();
                $this->seedInventoryDocs();
                $this->seedFinance();
                $this->seedSync();
                $this->seedNotifications();
            });
        } finally {
            DB::setDefaultConnection($original);
        }
    }

    private function seedMaster(): void
    {
        $db = DB::connection('ec');

        $this->platforms = [];
        foreach (['PA' => '演示平台 A', 'PB' => '演示平台 B', 'PC' => '演示平台 C'] as $code => $name) {
            $this->platforms[$code] = $db->table('platforms')->insertGetId([
                'code' => $code, 'name' => $name, 'icon' => 'fa-store', 'status' => 'active',
                'capabilities' => json_encode(['order' => true, 'product' => true, 'inventory' => true]),
                'sort' => (int) substr($code, 2, 1), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $shopRows = [
            ['SHOP-01', 'PA', '旗舰自营店', '旗舰店', 'authorized'],
            ['SHOP-02', 'PA', '家居专营店', '专营店', 'authorized'],
            ['SHOP-03', 'PB', '小家电旗舰店', '旗舰店', 'authorized'],
            ['SHOP-04', 'PB', '生活百货店', '专营店', 'expiring'],
            ['SHOP-05', 'PC', '内容电商小店', '自营店', 'authorized'],
        ];

        $this->shops = [];
        foreach ($shopRows as [$code, $platform, $name, $type, $auth]) {
            $id = $db->table('shops')->insertGetId([
                'code' => $code, 'platform_id' => $this->platforms[$platform], 'name' => $name,
                'nickname' => $name, 'shop_type' => $type, 'contact' => '演示客服', 'phone' => '13800000000',
                'address' => '杭州市滨江区演示路 8 号', 'status' => 'active', 'auth_status' => $auth,
                'owner' => '店铺运营部', 'last_synced_at' => now()->subMinutes(random_int(5, 180)),
                'settings' => json_encode(['currency' => 'CNY']), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->shops[$code] = $id;
            $db->table('shop_credentials')->insert([
                'shop_id' => $id, 'credential_type' => 'api_token',
                'app_key_masked' => 'AK****' . substr($code, -2), 'token_masked' => 'TOK****' . substr($code, -2),
                'expires_at' => $auth === 'expiring' ? now()->subDay() : now()->addMonth(),
                'auth_status' => $auth, 'last_verified_at' => now()->subHour(), 'remark' => '本地演示脱敏凭证，不发起真实授权',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->warehouses = [];
        foreach (['WH-EAST' => '华东仓', 'WH-SOUTH' => '华南仓'] as $code => $name) {
            $this->warehouses[$code] = $db->table('warehouses')->insertGetId([
                'code' => $code, 'name' => $name, 'address' => $name === '华东仓' ? '杭州萧山仓' : '广州番禺仓',
                'manager' => '仓储部', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->groups = [];
        foreach (['VIP' => 'VIP 会员', 'OLD' => '老客复购', 'NEW' => '新客', 'WHOLESALE' => '批量采购'] as $code => $name) {
            $this->groups[$code] = $db->table('customer_groups')->insertGetId([
                'code' => $code, 'name' => $name, 'rule' => '演示静态标签', 'remark' => '客户分组演示口径',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function seedCatalog(): void
    {
        $db = DB::connection('ec');
        $brandNames = ['云汇家居', '优品生活', '小电科技', '佳选百货'];
        $categoryNames = ['厨房用品', '收纳整理', '小家电', '清洁工具', '布艺家纺', '餐具茶具', '照明灯具', '个人护理'];
        $this->brands = [];
        foreach ($brandNames as $i => $name) {
            $this->brands[] = $db->table('brands')->insertGetId([
                'code' => 'BR-' . str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT), 'name' => $name,
                'remark' => '演示品牌', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->categories = [];
        foreach ($categoryNames as $i => $name) {
            $this->categories[] = $db->table('categories')->insertGetId([
                'parent_id' => null, 'name' => $name, 'sort' => $i + 1, 'status' => 'active',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->skus = [];
        $shopCodes = array_values($this->shops);

        for ($p = 1; $p <= 20; $p++) {
            $productId = $db->table('products')->insertGetId([
                'code' => 'SPU-' . str_pad((string) $p, 4, '0', STR_PAD_LEFT),
                'name' => $categoryNames[($p - 1) % count($categoryNames)] . '演示商品 ' . $p,
                'brand_id' => $this->brands[$p % count($this->brands)],
                'category_id' => $this->categories[$p % count($this->categories)],
                'main_image' => null, 'unit' => '件', 'description' => '多平台统一管理演示商品，不对应真实在售链接。',
                'status' => 'listed', 'weight' => 0.5, 'volume' => 0.01, 'listed_at' => now()->subDays($p),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->productIds[] = $productId;

            for ($s = 1; $s <= 2; $s++) {
                $skuCode = 'SKU-' . str_pad((string) (($p - 1) * 2 + $s), 5, '0', STR_PAD_LEFT);
                $price = 29 + $p * 3 + $s * 10;
                $skuId = $db->table('product_skus')->insertGetId([
                    'product_id' => $productId, 'sku_code' => $skuCode, 'barcode' => '69' . str_pad((string) $p, 10, '0', STR_PAD_LEFT),
                    'specs' => json_encode(['规格' => $s === 1 ? '标准款' : '套装款']), 'cost_price' => round($price * 0.65, 2),
                    'sale_price' => $price, 'weight' => 0.5, 'status' => 'active', 'stock_qty' => 60,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->skus[] = $skuId;

                $shopId = $shopCodes[($p + $s) % count($shopCodes)];
                $db->table('platform_sku_mappings')->insert([
                    'sku_id' => $skuId, 'shop_id' => $shopId,
                    'platform_sku' => 'PSKU-' . $skuCode, 'platform_product_no' => 'P' . str_pad((string) $productId, 6, '0', STR_PAD_LEFT),
                    'platform_url' => null, 'publish_status' => $s === 1 ? 'listed' : 'draft',
                    'sync_status' => $s === 1 ? 'success' : 'pending', 'published_at' => now()->subDays($p),
                    'fail_reason' => null, 'created_at' => now(), 'updated_at' => now(),
                ]);

                $warehouseId = array_values($this->warehouses)[($p + $s) % 2];
                $db->table('inventories')->insert([
                    'sku_id' => $skuId, 'warehouse_id' => $warehouseId, 'available_qty' => 20 + (($p + $s) % 5) * 15,
                    'reserved_qty' => $s === 1 ? 2 : 0, 'in_transit_qty' => 0, 'safety_min' => 10, 'safety_max' => 100,
                    'last_changed_at' => now()->subDays(1), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    private function seedProductImages(): void
    {
        $db = DB::connection('ec');
        $placeholder = 'assets/ec/img/product.svg';
        foreach ($this->productIds as $productId) {
            $db->table('product_images')->insert([
                ['product_id' => $productId, 'sku_id' => null, 'path' => $placeholder, 'sort' => 1, 'is_main' => 1, 'created_at' => now(), 'updated_at' => now()],
                ['product_id' => $productId, 'sku_id' => null, 'path' => $placeholder, 'sort' => 2, 'is_main' => 0, 'created_at' => now(), 'updated_at' => now()],
                ['product_id' => $productId, 'sku_id' => null, 'path' => $placeholder, 'sort' => 3, 'is_main' => 0, 'created_at' => now(), 'updated_at' => now()],
            ]);
            $db->table('products')->where('id', $productId)->update(['main_image' => $placeholder, 'updated_at' => now()]);
        }
    }

    private function seedOrders(): void
    {
        $db = DB::connection('ec');
        $statuses = ['pending_payment', 'paid', 'shipped', 'completed', 'cancelled'];
        $paymentStatus = ['pending_payment' => 'unpaid', 'paid' => 'paid', 'shipped' => 'paid', 'completed' => 'paid', 'cancelled' => 'refunded'];
        $customerIds = [];

        for ($c = 1; $c <= 20; $c++) {
            $customerIds[] = $db->table('customers')->insertGetId([
                'platform_customer_no' => 'PC-' . str_pad((string) $c, 5, '0', STR_PAD_LEFT),
                'nickname' => '演示买家' . $c, 'group_id' => array_values($this->groups)[$c % 4],
                'total_orders' => random_int(1, 8), 'total_amount' => random_int(200, 5000),
                'last_order_at' => now()->subDays(random_int(1, 30)), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        for ($i = 1; $i <= 60; $i++) {
            $shopId = array_values($this->shops)[$i % count($this->shops)];
            $skuId = $this->skus[$i % count($this->skus)];
            $status = $statuses[$i % count($statuses)];
            $qty = $i % 3 === 0 ? 2 : 1;
            $price = 39 + ($i % 10) * 5;
            $amount = round($price * $qty, 2);
            $orderedAt = now()->subDays(30 - $i % 30);

            $orderId = $db->table('platform_orders')->insertGetId([
                'order_no' => 'SO-' . str_pad((string) $i, 6, '0', STR_PAD_LEFT),
                'platform_order_no' => 'PT' . str_pad((string) (100000 + $i), 8, '0', STR_PAD_LEFT),
                'shop_id' => $shopId, 'buyer_nick' => '演示买家' . (($i % 20) + 1),
                'total_amount' => $amount, 'discount' => $i % 4 === 0 ? 10 : 0, 'shipping_fee' => 0,
                'paid_amount' => $status === 'pending_payment' || $status === 'cancelled' ? 0 : $amount,
                'order_status' => $status, 'payment_status' => $paymentStatus[$status],
                'ordered_at' => $orderedAt, 'paid_at' => in_array($status, ['paid', 'shipped', 'completed'], true) ? $orderedAt->addMinutes(20) : null,
                'shipped_at' => in_array($status, ['shipped', 'completed'], true) ? $orderedAt->addDay() : null,
                'completed_at' => $status === 'completed' ? $orderedAt->addDays(3) : null,
                'exception_flag' => $i % 8 === 0, 'remark' => $i % 8 === 0 ? '地址待确认' : null,
                'raw_data' => json_encode(['source' => 'local-demo']), 'created_at' => $orderedAt, 'updated_at' => now(),
            ]);

            $itemId = $db->table('order_items')->insertGetId([
                'order_id' => $orderId, 'sku_id' => $skuId, 'platform_sku' => 'PSKU-' . $skuId,
                'title' => '演示商品 ' . $skuId, 'specs' => json_encode(['规格' => '标准款']),
                'quantity' => $qty, 'price' => $price, 'subtotal' => $amount, 'aftersale_flag' => $i % 7 === 0,
                'created_at' => $orderedAt, 'updated_at' => now(),
            ]);

            $db->table('order_addresses')->insert([
                'order_id' => $orderId, 'recipient' => '演示收件人', 'phone' => '139' . str_pad((string) $i, 8, '0', STR_PAD_LEFT),
                'province' => '浙江省', 'city' => '杭州市', 'district' => '滨江区', 'address' => '演示路 ' . $i . ' 号',
                'delivery_method' => '快递', 'created_at' => $orderedAt, 'updated_at' => now(),
            ]);

            $db->table('order_payments')->insert([
                'order_id' => $orderId, 'channel' => $status === 'cancelled' ? 'none' : 'platform_wallet',
                'transaction_no' => 'TX-' . $orderId, 'amount' => $amount, 'status' => $paymentStatus[$status],
                'paid_at' => in_array($status, ['paid', 'shipped', 'completed'], true) ? $orderedAt->addMinutes(20) : null,
                'serial_no' => 'SER-' . $orderId, 'created_at' => $orderedAt, 'updated_at' => now(),
            ]);

            $db->table('order_status_logs')->insert([
                'order_id' => $orderId, 'status' => $status, 'action_type' => 'seed', 'user_id' => null,
                'remark' => '演示初始化状态', 'created_at' => now(),
            ]);

            if (in_array($status, ['paid', 'shipped', 'completed'], true)) {
                $db->table('fulfillment_orders')->insert([
                    'order_id' => $orderId, 'warehouse_id' => array_values($this->warehouses)[$i % 2],
                    'status' => $status === 'paid' ? 'picked' : 'shipped',
                    'picked_by' => null, 'checked_by' => null, 'packed_by' => null, 'shipped_by' => null,
                    'picked_at' => $orderedAt->addMinutes(30), 'checked_at' => $orderedAt->addMinutes(40),
                    'packed_at' => $orderedAt->addMinutes(50), 'shipped_at' => $status === 'paid' ? null : $orderedAt->addDay(),
                    'logistics_company' => $status === 'paid' ? null : '演示物流', 'tracking_no' => $status === 'paid' ? null : 'SF' . str_pad((string) $orderId, 10, '0', STR_PAD_LEFT),
                    'remark' => '本地模拟履约单', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            if ($i % 7 === 0) {
                $db->table('after_sales')->insert([
                    'code' => 'AS-' . str_pad((string) $i, 5, '0', STR_PAD_LEFT), 'order_id' => $orderId,
                    'order_item_id' => $itemId, 'type' => $i % 3 === 0 ? 'refund' : ($i % 3 === 1 ? 'return' : 'exchange'),
                    'reason' => '演示售后原因', 'evidence' => '本地演示凭证说明',
                    'status' => ['applied', 'approved', 'completed'][$i % 3], 'amount' => $amount, 'handler_id' => null,
                    'handled_at' => ['applied' => null, 'approved' => now()->subDay(), 'completed' => now()->subDay()][['applied','approved','completed'][$i % 3]],
                    'return_tracking_no' => null, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    private function seedInventoryDocs(): void
    {
        $db = DB::connection('ec');
        $warehouses = array_values($this->warehouses);
        if (empty($this->skus) || empty($warehouses)) {
            return;
        }
        $wh1 = $warehouses[0];
        $wh2 = $warehouses[1] ?? $wh1;
        $skuId = $this->skus[0];

        $docs = [
            ['code' => 'IN-' . date('YmdHis') . '-1', 'type' => 'inbound', 'warehouse_id' => $wh1, 'remark' => '采购到货入库', 'qty' => 30],
            ['code' => 'OUT-' . date('YmdHis') . '-1', 'type' => 'outbound', 'warehouse_id' => $wh1, 'remark' => '订单销售出库', 'qty' => 12],
            ['code' => 'TR-' . date('YmdHis') . '-1', 'type' => 'transfer', 'warehouse_id' => $wh2, 'remark' => '华东仓调拨至华南仓', 'qty' => 10],
            ['code' => 'CK-' . date('YmdHis') . '-2', 'type' => 'check', 'warehouse_id' => $wh1, 'remark' => '月度库存盘点校准', 'qty' => 0],
        ];
        foreach ($docs as $doc) {
            $docId = $db->table('inventory_documents')->insertGetId([
                'code' => $doc['code'], 'type' => $doc['type'], 'warehouse_id' => $doc['warehouse_id'],
                'status' => 'completed', 'remark' => $doc['remark'], 'operator_id' => null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $balance = (int) $db->table('inventories')->where('sku_id', $skuId)->where('warehouse_id', $doc['warehouse_id'])->value('available_qty') ?: 20;
            $db->table('inventory_flows')->insert([
                'document_id' => $docId, 'sku_id' => $skuId, 'warehouse_id' => $doc['warehouse_id'],
                'quantity' => $doc['qty'], 'balance' => $balance, 'remark' => $doc['remark'], 'created_at' => now(),
            ]);
        }

        // 调拨在两仓各记一条流水，便于台账追溯来源去向。
        $db->table('inventory_flows')->insert([
            'document_id' => $db->table('inventory_documents')->where('code', $docs[0]['code'])->value('id'),
            'sku_id' => $skuId, 'warehouse_id' => $wh1, 'quantity' => -10, 'balance' => 10,
            'remark' => '调拨出库（华东仓）', 'created_at' => now(),
        ]);

        // 待发货订单预留样例。
        $paidOrders = $db->table('platform_orders')->where('order_status', 'paid')->take(3)->get();
        foreach ($paidOrders as $order) {
            $item = $db->table('order_items')->where('order_id', $order->id)->first();
            if (! $item || ! $item->sku_id) {
                continue;
            }
            $db->table('inventory_reservations')->insert([
                'order_id' => $order->id, 'sku_id' => $item->sku_id, 'qty' => (int) $item->quantity,
                'status' => 'reserved', 'reserved_at' => now()->subMinutes(30), 'released_at' => null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // 制造一条低于安全库存的预警样例。
        $db->table('inventories')->orderBy('id')->limit(1)->update([
            'available_qty' => 3, 'last_changed_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function seedFinance(): void
    {
        $db = DB::connection('ec');
        $shops = array_values($this->shops);

        foreach ($shops as $idx => $shopId) {
            $period = now()->subMonth()->format('Y-m');
            $orderAmount = 12000 + $idx * 1800;
            $refund = 800 + $idx * 120;
            $commission = round($orderAmount * 0.05, 2);
            $receivable = round($orderAmount - $refund - $commission, 2);

            $db->table('financial_transactions')->insert([
                'type' => 'order', 'shop_id' => $shopId, 'order_no' => null, 'settlement_no' => 'ST-' . str_pad((string) ($idx + 1), 5, '0', STR_PAD_LEFT),
                'amount' => $receivable, 'channel' => 'platform_settlement', 'occurred_at' => now()->subDays(3),
                'remark' => '演示店铺结算流水', 'created_at' => now(), 'updated_at' => now(),
            ]);

            $db->table('reconciles')->insert([
                'shop_id' => $shopId, 'period' => $period, 'order_amount' => $orderAmount, 'refund_amount' => $refund,
                'commission' => $commission, 'receivable' => $receivable, 'difference' => 0,
                'status' => $idx % 2 === 0 ? 'matched' : 'pending', 'created_at' => now(), 'updated_at' => now(),
            ]);

            $db->table('settlements')->insert([
                'settlement_no' => 'ST-' . str_pad((string) ($idx + 1), 5, '0', STR_PAD_LEFT),
                'platform_id' => array_values($this->platforms)[$idx % 3], 'shop_id' => $shopId,
                'period' => $period, 'payable_amount' => $receivable, 'status' => $idx % 2 === 0 ? 'settled' : 'pending',
                'settled_at' => $idx % 2 === 0 ? now()->subDays(2) : null, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // 上一期（已对账、已结算）样例，支撑两期财务报表与对账页面。
        $prevPeriod = now()->subMonths(2)->format('Y-m');
        foreach ($shops as $idx => $shopId) {
            $prevAmount = 9000 + $idx * 1500;
            $db->table('financial_transactions')->insert([
                'type' => 'order', 'shop_id' => $shopId, 'order_no' => null, 'settlement_no' => 'ST-PREV-' . str_pad((string) ($idx + 1), 5, '0', STR_PAD_LEFT),
                'amount' => $prevAmount, 'channel' => 'platform_settlement', 'occurred_at' => now()->subDays(25),
                'remark' => '上期店铺结算流水', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $db->table('reconciles')->insert([
                'shop_id' => $shopId, 'period' => $prevPeriod, 'order_amount' => $prevAmount + 600, 'refund_amount' => 300,
                'commission' => round(($prevAmount + 600) * 0.05, 2), 'receivable' => $prevAmount, 'difference' => 0,
                'status' => 'matched', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $db->table('settlements')->insert([
                'settlement_no' => 'ST-PREV-' . str_pad((string) ($idx + 1), 5, '0', STR_PAD_LEFT),
                'platform_id' => array_values($this->platforms)[$idx % 3], 'shop_id' => $shopId,
                'period' => $prevPeriod, 'payable_amount' => $prevAmount, 'status' => 'settled',
                'settled_at' => now()->subDays(20), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function seedSync(): void
    {
        $db = DB::connection('ec');

        foreach ($this->shops as $code => $shopId) {
            foreach (['order', 'product', 'inventory'] as $object) {
                $db->table('sync_cursors')->insert([
                    'shop_id' => $shopId, 'object_type' => $object, 'cursor' => 'cursor-' . $code . '-' . $object,
                    'last_synced_at' => now()->subMinutes(20), 'watermark' => now()->subDay()->toISOString(),
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                $db->table('sync_tasks')->insert([
                    'shop_id' => $shopId, 'object_type' => $object, 'trigger' => 'manual',
                    'status' => 'success', 'duration_ms' => random_int(80, 500), 'message' => '本地模拟同步完成',
                    'started_at' => now()->subMinutes(20), 'finished_at' => now()->subMinutes(19),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            $db->table('inventory_sync_logs')->insert([
                'shop_id' => $shopId, 'sku_id' => $this->skus[array_key_first($this->skus)], 'direction' => 'push',
                'quantity' => 50, 'status' => 'success', 'message' => '库存本地模拟下发成功', 'synced_at' => now()->subMinutes(15),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // 失败样例：凭证过期拉单失败、未映射 SKU 库存下发被拒。
        $firstShop = array_values($this->shops)[0];
        $db->table('sync_tasks')->insert([
            'shop_id' => $firstShop, 'object_type' => 'order', 'trigger' => 'auto',
            'status' => 'failed', 'duration_ms' => 1200, 'message' => '店铺凭证已过期，拉取订单失败（本地模拟）',
            'started_at' => now()->subMinutes(10), 'finished_at' => now()->subMinutes(9),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $db->table('inventory_sync_logs')->insert([
            'shop_id' => $firstShop, 'sku_id' => $this->skus[array_key_first($this->skus)], 'direction' => 'push',
            'quantity' => 20, 'status' => 'failed', 'message' => '平台 SKU 未映射，库存下发被拒绝（本地模拟）',
            'synced_at' => now()->subMinutes(8), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function seedNotifications(): void
    {
        $admin = DB::connection('ec')->table('users')->where('username', 'admin')->first();
        if (! $admin) {
            return;
        }

        DB::connection('ec')->table('ec_notifications')->insert([
            ['user_id' => $admin->id, 'title' => 'EC 演示系统已就绪', 'body' => '多平台店铺、商品、订单、库存、售后、客户与财务台账均可走查。', 'read_at' => null, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $admin->id, 'title' => '库存预警演示', 'body' => '部分 SKU 低于安全库存，请在库存预警页面查看。', 'read_at' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }
}
