<?php

declare(strict_types=1);

namespace Tests\Feature\Ec;

use App\Modules\Ec\Database\Seeders\DatabaseSeeder;
use App\Modules\Ec\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExtensionDomainFlowTest extends TestCase
{
    private string $suffix;

    protected function setUp(): void
    {
        parent::setUp();
        DB::setDefaultConnection('ec');
        $this->suffix = (string) random_int(100000, 999999);

        if (DB::connection('ec')->table('users')->count() === 0) {
            $this->seed(DatabaseSeeder::class);
        }
    }

    private function user(string $username): User
    {
        return User::query()->where('username', $username)->firstOrFail();
    }

    public function test_finance_can_manage_currency_and_rate(): void
    {
        $finance = $this->user('finance');
        $code = 'JP' . substr($this->suffix, -4);

        $this->actingAs($finance, 'ec')->get(route('ec.currency.index'))->assertOk();

        $this->actingAs($finance, 'ec')->post(route('ec.currency.store'), [
            'code' => $code, 'name' => '日元', 'symbol' => 'JP¥', 'decimal_places' => 0,
            'is_base' => false, 'status' => 'active',
        ])->assertRedirect(route('ec.currency.index'));
        $this->assertDatabaseHas('currencies', ['code' => $code, 'name' => '日元']);

        $this->actingAs($finance, 'ec')->post(route('ec.rate.store'), [
            'base_code' => 'CNY', 'target_code' => $code, 'rate' => 21.5,
            'rate_date' => now()->toDateString(), 'status' => 'active',
        ])->assertRedirect(route('ec.currency.index'));
        $this->assertDatabaseHas('exchange_rates', ['base_code' => 'CNY', 'target_code' => $code, 'rate' => 21.5]);
    }

    public function test_warehouse_can_run_purchase_loop_to_inbound(): void
    {
        $db = DB::connection('ec');
        $warehouse = $this->user('warehouse');
        $skuId = $db->table('product_skus')->value('id');
        $warehouseId = $db->table('warehouses')->where('status', 'active')->value('id');
        $before = (int) ($db->table('inventories')->where('sku_id', $skuId)->where('warehouse_id', $warehouseId)->value('available_qty') ?? 0);

        $this->actingAs($warehouse, 'ec')->get(route('ec.supplier.index'))->assertOk();
        $this->actingAs($warehouse, 'ec')->get(route('ec.request.index'))->assertOk();
        $this->actingAs($warehouse, 'ec')->get(route('ec.po.index'))->assertOk();

        $supplierCode = 'SUP-' . $this->suffix;
        $this->actingAs($warehouse, 'ec')->post(route('ec.supplier.store'), [
            'code' => $supplierCode, 'name' => '测试供应商' . $this->suffix, 'contact' => '甲', 'phone' => '13900000000',
            'settlement_method' => '月结30天', 'status' => 'active',
        ])->assertRedirect(route('ec.supplier.index'));
        $supplierId = $db->table('suppliers')->where('code', $supplierCode)->value('id');

        $reason = '测试补货' . $this->suffix;
        $this->actingAs($warehouse, 'ec')->post(route('ec.request.store'), [
            'supplier_id' => $supplierId, 'sku_id' => $skuId, 'qty' => 12, 'reason' => $reason,
        ])->assertRedirect(route('ec.request.index'));
        $requestId = $db->table('purchase_requests')->where('reason', $reason)->value('id');

        $this->actingAs($warehouse, 'ec')->post(route('ec.request.approve', [$requestId, 'approved']))
            ->assertRedirect(route('ec.request.index'));
        $this->assertDatabaseHas('purchase_requests', ['id' => $requestId, 'status' => 'approved']);

        $this->actingAs($warehouse, 'ec')->post(route('ec.po.store'), [
            'supplier_id' => $supplierId, 'warehouse_id' => $warehouseId, 'request_id' => $requestId,
            'sku_id' => $skuId, 'qty' => 12, 'price' => 10,
        ])->assertRedirect(route('ec.po.index'));
        $poId = $db->table('purchase_orders')->orderByDesc('id')->value('id');

        $this->actingAs($warehouse, 'ec')->post(route('ec.po.arrive', $poId))
            ->assertRedirect(route('ec.po.index'));

        $this->assertDatabaseHas('purchase_orders', ['id' => $poId, 'status' => 'arrived']);
        $this->assertDatabaseHas('inventories', [
            'sku_id' => $skuId, 'warehouse_id' => $warehouseId, 'available_qty' => $before + 12,
        ]);
    }

    public function test_product_specialist_can_manage_promotion(): void
    {
        $product = $this->user('product');

        $this->actingAs($product, 'ec')->get(route('ec.promotion.index'))->assertOk();

        $promoCode = 'PROMO-' . $this->suffix;
        $this->actingAs($product, 'ec')->post(route('ec.promotion.store'), [
            'code' => $promoCode, 'name' => '测试满减' . $this->suffix, 'type' => 'full_reduction', 'scope' => '全站',
            'priority' => 10, 'threshold' => 100, 'discount_amount' => 20, 'status' => 'active',
        ])->assertRedirect(route('ec.promotion.index'));
        $this->assertDatabaseHas('promotions', ['code' => $promoCode, 'type' => 'full_reduction']);

        $couponCode = 'C-' . $this->suffix;
        $this->actingAs($product, 'ec')->post(route('ec.coupon.store'), [
            'code' => $couponCode, 'name' => '测试券' . $this->suffix, 'type' => 'amount', 'value' => 10, 'threshold' => 0,
            'total_qty' => 100, 'status' => 'active',
        ])->assertRedirect(route('ec.promotion.index'));
        $this->assertDatabaseHas('coupons', ['code' => $couponCode, 'type' => 'amount']);

        $ruleCode = 'R-' . $this->suffix;
        $this->actingAs($product, 'ec')->post(route('ec.rule.store'), [
            'code' => $ruleCode, 'name' => '测试规则' . $this->suffix, 'target' => 'category',
            'condition' => '指定类目', 'action' => '9 折', 'priority' => 1, 'status' => 'active',
        ])->assertRedirect(route('ec.promotion.index'));
        $this->assertDatabaseHas('price_rules', ['code' => $ruleCode, 'target' => 'category']);
    }

    public function test_warehouse_can_register_location_and_batch(): void
    {
        $db = DB::connection('ec');
        $warehouse = $this->user('warehouse');
        $skuId = $db->table('product_skus')->value('id');
        $warehouseId = $db->table('warehouses')->where('status', 'active')->value('id');

        $this->actingAs($warehouse, 'ec')->get(route('ec.batch.index'))->assertOk();

        $locCode = 'Z-' . $this->suffix;
        $this->actingAs($warehouse, 'ec')->post(route('ec.location.store'), [
            'code' => $locCode, 'warehouse_id' => $warehouseId, 'aisle' => 'Z', 'shelf' => '01',
            'layer' => '01', 'capacity' => 200, 'status' => 'active',
        ])->assertRedirect(route('ec.batch.index'));
        $locationId = $db->table('warehouse_locations')->where('code', $locCode)->value('id');

        $batchNo = 'B-' . $this->suffix;
        $this->actingAs($warehouse, 'ec')->post(route('ec.batch.store'), [
            'sku_id' => $skuId, 'warehouse_id' => $warehouseId, 'location_id' => $locationId,
            'batch_no' => $batchNo, 'qty' => 30, 'locked' => false,
        ])->assertRedirect(route('ec.batch.index'));
        $this->assertDatabaseHas('inventory_batches', ['batch_no' => $batchNo, 'qty' => 30]);
    }

    public function test_warehouse_can_pick_review_pack_and_ship(): void
    {
        $db = DB::connection('ec');
        $warehouse = $this->user('warehouse');
        $orderId = $this->ensurePaidOrder($db);

        $this->actingAs($warehouse, 'ec')->get(route('ec.packing.index'))->assertOk();

        $this->actingAs($warehouse, 'ec')->post(route('ec.picking.store', $orderId), [])
            ->assertRedirect(route('ec.packing.index'));
        $taskId = $db->table('picking_tasks')->where('order_id', $orderId)->value('id');

        $this->actingAs($warehouse, 'ec')->post(route('ec.picking.done', $taskId))
            ->assertRedirect(route('ec.packing.index'));
        $this->actingAs($warehouse, 'ec')->post(route('ec.review', [$taskId, 'passed']))
            ->assertRedirect(route('ec.packing.index'));

        $item = $db->table('order_items')->where('order_id', $orderId)->first();
        $this->actingAs($warehouse, 'ec')->post(route('ec.package.store'), [
            'order_id' => $orderId, 'sku_id' => $item->sku_id, 'qty' => $item->quantity,
        ])->assertRedirect(route('ec.packing.index'));
        $packageId = $db->table('packages')->where('order_id', $orderId)->orderByDesc('id')->value('id');
        $expressId = $db->table('express_companies')->value('id');

        $this->actingAs($warehouse, 'ec')->post(route('ec.package.ship', $packageId), [
            'express_company_id' => $expressId, 'tracking_no' => 'YT' . $this->suffix,
        ])->assertRedirect(route('ec.packing.index'));

        $this->assertDatabaseHas('platform_orders', ['id' => $orderId, 'order_status' => 'shipped']);
    }

    public function test_manager_can_submit_and_decide_approval(): void
    {
        $db = DB::connection('ec');
        $manager = $this->user('manager');
        $title = '测试审批：调价申请' . $this->suffix;

        $this->actingAs($manager, 'ec')->get(route('ec.approval.index'))->assertOk();

        $this->actingAs($manager, 'ec')->post(route('ec.approval.instance.store'), [
            'business_type' => 'price_change', 'title' => $title,
        ])->assertRedirect(route('ec.approval.index'));
        $instanceId = $db->table('approval_instances')->where('title', $title)->value('id');

        $this->actingAs($manager, 'ec')->post(route('ec.approval.decide', [$instanceId, 'approved']))
            ->assertRedirect(route('ec.approval.index'));
        $this->assertDatabaseHas('approval_instances', ['id' => $instanceId, 'status' => 'approved']);
    }

    public function test_purchase_request_submit_creates_instance_and_writeback_on_decide(): void
    {
        $db = DB::connection('ec');
        $warehouse = $this->user('warehouse');
        $manager = $this->user('manager');
        $skuId = $db->table('product_skus')->value('id');
        $supplierId = $db->table('suppliers')->value('id');

        $reason = '审批回写' . $this->suffix;
        $this->actingAs($warehouse, 'ec')->post(route('ec.request.store'), [
            'supplier_id' => $supplierId, 'sku_id' => $skuId, 'qty' => 5, 'reason' => $reason,
        ])->assertRedirect(route('ec.request.index'));
        $requestId = $db->table('purchase_requests')->where('reason', $reason)->value('id');

        $this->actingAs($warehouse, 'ec')->post(route('ec.request.approve', [$requestId, 'submit']))
            ->assertRedirect(route('ec.request.index'));
        $instance = $db->table('approval_instances')
            ->where('business_type', 'purchase_request')->where('business_id', $requestId)->firstOrFail();

        $this->actingAs($manager, 'ec')->post(route('ec.approval.decide', [$instance->id, 'approved']))
            ->assertRedirect(route('ec.approval.index'));

        $this->assertDatabaseHas('purchase_requests', ['id' => $requestId, 'status' => 'approved']);
        $this->assertDatabaseHas('approval_instances', ['id' => $instance->id, 'status' => 'approved']);
    }

    public function test_aftersale_approval_writeback_maps_status(): void
    {
        $db = DB::connection('ec');
        $manager = $this->user('manager');
        $aftersale = $db->table('after_sales')->firstOrFail();

        $instanceId = $db->table('approval_instances')->insertGetId([
            'code' => 'AP-TEST-' . $this->suffix, 'business_type' => 'aftersale',
            'business_id' => $aftersale->id, 'title' => '售后审批回写演示',
            'initiator_id' => $manager->id, 'status' => 'submitted', 'current_node' => '第一审批节点',
            'remark' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $db->table('approval_nodes')->insert([
            'instance_id' => $instanceId, 'node_name' => '第一审批节点', 'approver_id' => null,
            'status' => 'pending', 'comment' => null, 'acted_at' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($manager, 'ec')->post(route('ec.approval.decide', [$instanceId, 'approved']))
            ->assertRedirect(route('ec.approval.index'));

        $this->assertDatabaseHas('after_sales', ['id' => $aftersale->id, 'status' => 'approved']);
    }

    public function test_purchase_request_rejected_writeback(): void
    {
        $db = DB::connection('ec');
        $warehouse = $this->user('warehouse');
        $manager = $this->user('manager');
        $skuId = $db->table('product_skus')->value('id');
        $supplierId = $db->table('suppliers')->value('id');

        $reason = '驳回回写' . $this->suffix;
        $this->actingAs($warehouse, 'ec')->post(route('ec.request.store'), [
            'supplier_id' => $supplierId, 'sku_id' => $skuId, 'qty' => 5, 'reason' => $reason,
        ])->assertRedirect(route('ec.request.index'));
        $requestId = $db->table('purchase_requests')->where('reason', $reason)->value('id');

        $this->actingAs($warehouse, 'ec')->post(route('ec.request.approve', [$requestId, 'submit']))
            ->assertRedirect(route('ec.request.index'));
        $instance = $db->table('approval_instances')
            ->where('business_type', 'purchase_request')->where('business_id', $requestId)->firstOrFail();

        $this->actingAs($manager, 'ec')->post(route('ec.approval.decide', [$instance->id, 'rejected']))
            ->assertRedirect(route('ec.approval.index'));

        $this->assertDatabaseHas('purchase_requests', ['id' => $requestId, 'status' => 'rejected']);
        $this->assertDatabaseHas('approval_instances', ['id' => $instance->id, 'status' => 'rejected']);
    }

    public function test_aftersale_rejected_writeback(): void
    {
        $db = DB::connection('ec');
        $manager = $this->user('manager');
        $order = $db->table('platform_orders')->firstOrFail();
        $aftersaleId = $db->table('after_sales')->insertGetId([
            'code' => 'AS-REJ-' . $this->suffix, 'order_id' => $order->id, 'order_item_id' => null,
            'type' => 'refund', 'reason' => '驳回演示', 'evidence' => null, 'status' => 'applied',
            'amount' => 10, 'handler_id' => null, 'handled_at' => null, 'return_tracking_no' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $instanceId = $db->table('approval_instances')->insertGetId([
            'code' => 'AP-REJ-' . $this->suffix, 'business_type' => 'aftersale',
            'business_id' => $aftersaleId, 'title' => '售后驳回演示',
            'initiator_id' => $manager->id, 'status' => 'submitted', 'current_node' => '第一审批节点',
            'remark' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $db->table('approval_nodes')->insert([
            'instance_id' => $instanceId, 'node_name' => '第一审批节点', 'approver_id' => null,
            'status' => 'pending', 'comment' => null, 'acted_at' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($manager, 'ec')->post(route('ec.approval.decide', [$instanceId, 'rejected']))
            ->assertRedirect(route('ec.approval.index'));

        $this->assertDatabaseHas('after_sales', ['id' => $aftersaleId, 'status' => 'rejected']);
    }

    public function test_product_specialist_can_trial_order_discounts(): void
    {
        $db = DB::connection('ec');
        $product = $this->user('product');
        $order = $db->table('platform_orders')->firstOrFail();
        $subtotal = (float) $db->table('order_items')->where('order_id', $order->id)->sum('subtotal');

        $this->actingAs($product, 'ec')->post(route('ec.promotion.trial', $order->id))
            ->assertRedirect(route('ec.order.show', $order->id));

        $discountLines = $db->table('order_discounts')->where('order_id', $order->id)->get();
        $this->assertGreaterThan(0, $discountLines->count());
        $expectedDiscount = min((float) $discountLines->sum('discount_amount'), $subtotal);
        $this->assertDatabaseHas('platform_orders', [
            'id' => $order->id,
            'discount' => round($expectedDiscount, 2),
            'paid_amount' => round(max(0, $subtotal - $expectedDiscount + (float) $order->shipping_fee), 2),
        ]);
    }

    private function ensurePaidOrder($db): int
    {
        $order = $db->table('platform_orders')->where('order_status', 'paid')
            ->whereNotIn('id', function ($q) {
                $q->select('order_id')->from('picking_tasks');
            })->first();
        if ($order) {
            return $order->id;
        }

        $shopId = $db->table('shops')->value('id');
        $skuId = $db->table('product_skus')->value('id');
        $sku = $db->table('product_skus')->where('id', $skuId)->first();
        $orderId = $db->table('platform_orders')->insertGetId([
            'order_no' => 'SO-PACK-' . $this->suffix, 'platform_order_no' => 'PTPACK' . $this->suffix, 'shop_id' => $shopId,
            'buyer_nick' => '打包测试买家', 'total_amount' => 39, 'discount' => 0, 'shipping_fee' => 0,
            'paid_amount' => 39, 'order_status' => 'paid', 'payment_status' => 'paid',
            'ordered_at' => now(), 'paid_at' => now(), 'currency' => 'CNY', 'exchange_rate' => 1,
            'local_amount' => 39, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $db->table('order_items')->insert([
            'order_id' => $orderId, 'sku_id' => $skuId, 'platform_sku' => 'PSKU-TEST',
            'title' => $sku->sku_code, 'specs' => json_encode([]), 'quantity' => 1,
            'price' => 39, 'subtotal' => 39, 'currency' => 'CNY', 'aftersale_flag' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $orderId;
    }
}
