<?php

declare(strict_types=1);

namespace Tests\Feature\Ec;

use App\Modules\Ec\Database\Seeders\DatabaseSeeder;
use App\Modules\Ec\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrderInventoryFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::setDefaultConnection('ec');

        if (DB::connection('ec')->table('users')->count() === 0) {
            $this->seed(DatabaseSeeder::class);
        }
    }

    public function test_fulfillment_clerk_can_view_order_and_ship(): void
    {
        $db = DB::connection('ec');
        $clerk = User::query()->where('username', 'fulfillment')->firstOrFail();
        // 自足：取待付款订单先收款，避免依赖被其他用例改动的“已付款”种子数据
        $order = $db->table('platform_orders')->where('order_status', 'pending_payment')->firstOrFail();
        $this->actingAs($clerk, 'ec')->post(route('ec.order.pay', $order->id))->assertRedirect(route('ec.order.show', $order->id));

        $this->actingAs($clerk, 'ec')->get(route('ec.order.show', $order->id))->assertOk();

        $orderItems = $db->table('order_items')->where('order_id', $order->id)->get();
        $skuId = $orderItems->first()?->sku_id;
        $holding = $skuId ? $db->table('inventories')->where('sku_id', $skuId)->first() : null;
        $warehouseId = $holding?->warehouse_id ?? $db->table('warehouses')->where('status', 'active')->value('id');
        $this->actingAs($clerk, 'ec')
            ->post(route('ec.order.fulfillment', $order->id), [
                'warehouse_id' => $warehouseId,
                'logistics_company' => '顺丰速运',
                'tracking_no' => 'SF' . random_int(100000000, 999999999),
            ])->assertRedirect(route('ec.order.show', $order->id));

        $this->assertDatabaseHas('platform_orders', ['id' => $order->id, 'order_status' => 'shipped']);
    }

    public function test_ship_decrements_stock_and_marks_reservation_shipped(): void
    {
        $db = DB::connection('ec');
        $clerk = User::query()->where('username', 'fulfillment')->firstOrFail();
        $reserved = $this->ensureReservedOrder($db);
        $order = $db->table('platform_orders')->where('id', $reserved['order_id'])->firstOrFail();

        $item = $db->table('order_items')->where('order_id', $order->id)->firstOrFail();
        $qty = (int) $item->quantity;
        $holding = $db->table('inventories')->where('sku_id', $item->sku_id)->where('warehouse_id', $reserved['warehouse_id'])->first();
        $warehouseId = $reserved['warehouse_id'];
        $before = $holding ? (int) $holding->available_qty : 0;

        $this->actingAs($clerk, 'ec')->get(route('ec.order.show', $order->id))->assertOk();
        $this->actingAs($clerk, 'ec')
            ->post(route('ec.order.fulfillment', $order->id), [
                'warehouse_id' => $warehouseId,
                'logistics_company' => '顺丰速运',
                'tracking_no' => 'SF' . random_int(100000000, 999999999),
            ])->assertRedirect(route('ec.order.show', $order->id));

        // 订单置已发货
        $this->assertDatabaseHas('platform_orders', ['id' => $order->id, 'order_status' => 'shipped']);

        // 可用库存扣减与出库流水（负数量）
        $this->assertDatabaseHas('inventories', [
            'sku_id' => $item->sku_id, 'warehouse_id' => $warehouseId, 'available_qty' => $before - $qty,
        ]);
        $flow = $db->table('inventory_flows')
            ->where('sku_id', $item->sku_id)->where('warehouse_id', $warehouseId)
            ->where('quantity', '<', 0)->orderBy('id', 'desc')->first();
        $this->assertNotNull($flow, '发货应写出库流水');
        $this->assertSame(-$qty, (int) $flow->quantity);

        // 预留置为已发货
        $this->assertDatabaseHas('inventory_reservations', [
            'order_id' => $order->id, 'sku_id' => $item->sku_id, 'status' => 'shipped',
        ]);
    }

    public function test_service_can_process_aftersale_to_completed(): void
    {
        $db = DB::connection('ec');
        $service = User::query()->where('username', 'service')->firstOrFail();
        // 自足：先登记一条售后，再通过、完成，避免依赖被其他用例改动的种子状态
        $order = $db->table('platform_orders')->firstOrFail();
        $this->actingAs($service, 'ec')->post(route('ec.aftersale.store'), [
            'order_id' => $order->id, 'type' => 'refund', 'reason' => '演示测试售后', 'amount' => 10,
        ])->assertRedirect(route('ec.aftersale.show', $db->table('after_sales')->where('order_id', $order->id)->orderBy('id', 'desc')->value('id')));

        $sale = $db->table('after_sales')->where('order_id', $order->id)->orderBy('id', 'desc')->firstOrFail();
        $this->actingAs($service, 'ec')->get(route('ec.aftersale.show', $sale->id))->assertOk();
        $this->actingAs($service, 'ec')
            ->post(route('ec.aftersale.process', $sale->id), ['decision' => 'approved'])
            ->assertRedirect(route('ec.aftersale.show', $sale->id));

        $this->actingAs($service, 'ec')
            ->post(route('ec.aftersale.process', $sale->id), ['decision' => 'completed', 'return_tracking_no' => 'RT123456'])
            ->assertRedirect(route('ec.aftersale.show', $sale->id));

        $this->assertDatabaseHas('after_sales', ['id' => $sale->id, 'status' => 'completed', 'return_tracking_no' => 'RT123456']);
    }

    public function test_return_aftersale_restocks_inventory(): void
    {
        $db = DB::connection('ec');
        $service = User::query()->where('username', 'service')->firstOrFail();
        $ctx = $this->ensureReservedOrder($db);
        $before = (int) $db->table('inventories')
            ->where('sku_id', $ctx['sku_id'])->where('warehouse_id', $ctx['warehouse_id'])
            ->value('available_qty');
        $itemId = (int) $db->table('order_items')->where('order_id', $ctx['order_id'])->value('id');

        $this->actingAs($service, 'ec')->post(route('ec.aftersale.store'), [
            'order_id' => $ctx['order_id'], 'order_item_id' => $itemId,
            'type' => 'return', 'reason' => '退货回补测试', 'amount' => 39,
        ])->assertRedirect(route('ec.aftersale.show', $db->table('after_sales')->where('order_id', $ctx['order_id'])->orderBy('id', 'desc')->value('id')));

        $sale = $db->table('after_sales')->where('order_id', $ctx['order_id'])->orderBy('id', 'desc')->firstOrFail();
        $this->actingAs($service, 'ec')
            ->post(route('ec.aftersale.process', $sale->id), ['decision' => 'approved'])
            ->assertRedirect(route('ec.aftersale.show', $sale->id));
        $this->actingAs($service, 'ec')
            ->post(route('ec.aftersale.process', $sale->id), ['decision' => 'completed'])
            ->assertRedirect(route('ec.aftersale.show', $sale->id));

        $after = (int) $db->table('inventories')
            ->where('sku_id', $ctx['sku_id'])->where('warehouse_id', $ctx['warehouse_id'])
            ->value('available_qty');
        $this->assertSame($before + 1, $after);

        $flow = $db->table('inventory_flows')->where('sku_id', $ctx['sku_id'])->orderBy('id', 'desc')->first();
        $this->assertNotNull($flow);
        $this->assertSame(1, (int) $flow->quantity);
        $this->assertStringContainsString('售后退货入库', (string) $flow->remark);
    }

    public function test_cancel_order_releases_reservation(): void
    {
        $db = DB::connection('ec');
        $clerk = User::query()->where('username', 'fulfillment')->firstOrFail();
        $reserved = $this->ensureReservedOrder($db);
        $order = $db->table('platform_orders')->where('id', $reserved['order_id'])->firstOrFail();

        $this->actingAs($clerk, 'ec')
            ->post(route('ec.order.cancel', $order->id))
            ->assertRedirect(route('ec.order.show', $order->id));

        $this->assertDatabaseHas('platform_orders', ['id' => $order->id, 'order_status' => 'cancelled']);
        $this->assertDatabaseHas('inventory_reservations', [
            'order_id' => $order->id, 'sku_id' => $reserved['sku_id'], 'status' => 'released',
        ]);
    }

    public function test_warehouse_manager_can_adjust_stock(): void
    {
        $db = DB::connection('ec');
        $manager = User::query()->where('username', 'warehouse')->firstOrFail();
        $skuId = $db->table('product_skus')->value('id');
        $warehouseId = $db->table('warehouses')->where('status', 'active')->value('id');
        $before = (int) $db->table('inventories')->where('sku_id', $skuId)->where('warehouse_id', $warehouseId)->value('available_qty') ?? 0;

        $this->actingAs($manager, 'ec')->get(route('ec.inventory.adjust'))->assertOk();

        $this->actingAs($manager, 'ec')
            ->post(route('ec.inventory.adjust.store'), [
                'warehouse_id' => $warehouseId,
                'type' => 'inbound', 'remark' => '测试入库',
                'items' => [['sku_id' => $skuId, 'quantity' => 5]],
            ])->assertRedirect(route('ec.inventory.index'));

        $this->assertDatabaseHas('inventories', [
            'sku_id' => $skuId, 'warehouse_id' => $warehouseId, 'available_qty' => $before + 5,
        ]);
        $this->assertDatabaseHas('inventory_flows', ['sku_id' => $skuId, 'quantity' => 5]);

        $this->actingAs($manager, 'ec')->get(route('ec.inventory.reservations'))->assertOk();
    }

    /**
     * 自建一条已付款订单 + 明细 + 预留记录，并保证对应仓有充足可用库存，返回订单上下文。
     *
     * @return array{order_id:int, sku_id:int, warehouse_id:int}
     */
    private function ensureReservedOrder($db): array
    {
        $suffix = random_int(100000, 999999);
        $shopId = $db->table('shops')->where('status', '!=', 'closed')->value('id');
        $skuId = $db->table('product_skus')->where('status', 'active')->value('id');
        $warehouseId = $db->table('warehouses')->where('status', 'active')->value('id');

        // 保证可用库存充足，避免发货出库被可用库存校验拦截。
        $holding = $db->table('inventories')->where('sku_id', $skuId)->where('warehouse_id', $warehouseId)->first();
        if ($holding) {
            if ((int) $holding->available_qty < 10) {
                $db->table('inventories')->where('id', $holding->id)->update(['available_qty' => 20, 'updated_at' => now()]);
            }
        } else {
            $db->table('inventories')->insert([
                'sku_id' => $skuId, 'warehouse_id' => $warehouseId, 'available_qty' => 20,
                'reserved_qty' => 0, 'in_transit_qty' => 0, 'safety_min' => 10, 'safety_max' => 100,
                'last_changed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $orderId = $db->table('platform_orders')->insertGetId([
            'order_no' => 'SO-RESV-' . $suffix, 'platform_order_no' => 'PTRESV' . $suffix,
            'shop_id' => $shopId, 'buyer_nick' => '预留测试买家' . $suffix, 'total_amount' => 39,
            'discount' => 0, 'shipping_fee' => 0, 'paid_amount' => 39, 'order_status' => 'paid',
            'payment_status' => 'paid', 'ordered_at' => now(), 'currency' => 'CNY', 'exchange_rate' => 1,
            'local_amount' => 39, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $db->table('order_items')->insert([
            'order_id' => $orderId, 'sku_id' => $skuId, 'platform_sku' => 'PSKU' . $suffix, 'title' => '预留测试商品',
            'specs' => json_encode([]), 'quantity' => 1, 'price' => 39, 'subtotal' => 39,
            'aftersale_flag' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $db->table('inventory_reservations')->insert([
            'order_id' => $orderId, 'sku_id' => $skuId, 'qty' => 1, 'status' => 'reserved',
            'reserved_at' => now(), 'released_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['order_id' => $orderId, 'sku_id' => $skuId, 'warehouse_id' => $warehouseId];
    }
}
