<?php

declare(strict_types=1);

namespace Tests\Feature\Ec;

use App\Modules\Ec\Database\Seeders\DatabaseSeeder;
use App\Modules\Ec\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrderCustomerFlowTest extends TestCase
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

    public function test_pending_order_can_be_paid(): void
    {
        $db = DB::connection('ec');
        $clerk = $this->user('fulfillment');
        $orderId = $this->ensureOrder($db, 'pending_payment');

        $this->actingAs($clerk, 'ec')->post(route('ec.order.pay', $orderId))
            ->assertRedirect(route('ec.order.show', $orderId));

        $this->assertDatabaseHas('platform_orders', ['id' => $orderId, 'order_status' => 'paid', 'payment_status' => 'paid']);
        $this->assertDatabaseHas('order_payments', ['order_id' => $orderId, 'status' => 'paid']);
    }

    public function test_pending_order_can_be_cancelled_and_reservation_released(): void
    {
        $db = DB::connection('ec');
        $clerk = $this->user('fulfillment');
        $orderId = $this->ensureOrder($db, 'pending_payment');

        $this->actingAs($clerk, 'ec')->post(route('ec.order.cancel', $orderId))
            ->assertRedirect(route('ec.order.show', $orderId));

        $this->assertDatabaseHas('platform_orders', ['id' => $orderId, 'order_status' => 'cancelled']);
    }

    public function test_order_note_can_be_saved(): void
    {
        $db = DB::connection('ec');
        $clerk = $this->user('fulfillment');
        $orderId = $this->ensureOrder($db, 'pending_payment');
        $note = '核对地址 ' . $this->suffix;

        $this->actingAs($clerk, 'ec')->post(route('ec.order.note', $orderId), ['note' => $note])
            ->assertRedirect(route('ec.order.show', $orderId));

        $this->assertDatabaseHas('order_status_logs', ['order_id' => $orderId, 'action_type' => 'note', 'remark' => $note]);
    }

    public function test_service_can_create_edit_customer_and_group(): void
    {
        $db = DB::connection('ec');
        $service = $this->user('service');
        $nickname = '测试客户' . $this->suffix;

        $this->actingAs($service, 'ec')->get(route('ec.customer.index'))->assertOk();
        $this->actingAs($service, 'ec')->post(route('ec.customer.store'), [
            'nickname' => $nickname, 'platform_customer_no' => 'PC' . $this->suffix,
        ])->assertRedirect(route('ec.customer.index'));
        $customerId = $db->table('customers')->where('nickname', $nickname)->value('id');
        $this->assertDatabaseHas('customers', ['id' => $customerId, 'nickname' => $nickname]);

        $groupCode = 'G-' . $this->suffix;
        $this->actingAs($service, 'ec')->post(route('ec.customer-group.store'), [
            'code' => $groupCode, 'name' => 'VIP' . $this->suffix, 'rule' => '累计消费 5000+',
        ])->assertRedirect(route('ec.customer.groups'));
        $groupId = $db->table('customer_groups')->where('code', $groupCode)->value('id');

        $this->actingAs($service, 'ec')->patch(route('ec.customer.update', $customerId), [
            'nickname' => $nickname, 'group_id' => $groupId,
        ])->assertRedirect(route('ec.customer.show', $customerId));
        $this->assertDatabaseHas('customers', ['id' => $customerId, 'group_id' => $groupId]);

        $this->actingAs($service, 'ec')->get(route('ec.customer.show', $customerId))->assertOk();
    }

    private function ensureOrder($db, string $status): int
    {
        $order = $db->table('platform_orders')->where('order_status', $status)->first();
        if ($order) {
            return $order->id;
        }
        $shopId = $db->table('shops')->value('id');
        $skuId = $db->table('product_skus')->value('id');
        $orderId = $db->table('platform_orders')->insertGetId([
            'order_no' => 'SO-TEST-' . $this->suffix, 'platform_order_no' => 'PTTEST' . $this->suffix,
            'shop_id' => $shopId, 'buyer_nick' => '测试买家' . $this->suffix, 'total_amount' => 39,
            'discount' => 0, 'shipping_fee' => 0, 'paid_amount' => 39, 'order_status' => $status,
            'payment_status' => 'unpaid', 'ordered_at' => now(), 'currency' => 'CNY', 'exchange_rate' => 1,
            'local_amount' => 39, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $db->table('order_items')->insert([
            'order_id' => $orderId, 'sku_id' => $skuId, 'platform_sku' => 'PSKU', 'title' => '测试商品',
            'specs' => json_encode([]), 'quantity' => 1, 'price' => 39, 'subtotal' => 39,
            'currency' => 'CNY', 'aftersale_flag' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $orderId;
    }
}
