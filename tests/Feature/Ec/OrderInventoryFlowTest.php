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
        $order = $db->table('platform_orders')->where('order_status', 'paid')->firstOrFail();

        $this->actingAs($clerk, 'ec')->get(route('ec.order.show', $order->id))->assertOk();

        $warehouseId = $db->table('warehouses')->where('status', 'active')->value('id');
        $this->actingAs($clerk, 'ec')
            ->post(route('ec.order.fulfillment', $order->id), [
                'warehouse_id' => $warehouseId,
                'logistics_company' => '顺丰速运',
                'tracking_no' => 'SF' . random_int(100000000, 999999999),
            ])->assertRedirect(route('ec.order.show', $order->id));

        $this->assertDatabaseHas('platform_orders', ['id' => $order->id, 'order_status' => 'shipped']);
    }

    public function test_service_can_process_aftersale_to_completed(): void
    {
        $db = DB::connection('ec');
        $service = User::query()->where('username', 'service')->firstOrFail();
        $sale = $db->table('after_sales')->where('status', 'approved')->firstOrFail();

        $this->actingAs($service, 'ec')->get(route('ec.aftersale.show', $sale->id))->assertOk();

        $this->actingAs($service, 'ec')
            ->post(route('ec.aftersale.process', $sale->id), ['decision' => 'completed', 'return_tracking_no' => 'RT123456'])
            ->assertRedirect(route('ec.aftersale.show', $sale->id));

        $this->assertDatabaseHas('after_sales', ['id' => $sale->id, 'status' => 'completed', 'return_tracking_no' => 'RT123456']);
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
                'sku_id' => $skuId, 'warehouse_id' => $warehouseId,
                'type' => 'inbound', 'quantity' => 5, 'remark' => '测试入库',
            ])->assertRedirect(route('ec.inventory.index'));

        $this->assertDatabaseHas('inventories', [
            'sku_id' => $skuId, 'warehouse_id' => $warehouseId, 'available_qty' => $before + 5,
        ]);
        $this->assertDatabaseHas('inventory_flows', ['sku_id' => $skuId, 'quantity' => 5]);

        $this->actingAs($manager, 'ec')->get(route('ec.inventory.reservations'))->assertOk();
    }
}
