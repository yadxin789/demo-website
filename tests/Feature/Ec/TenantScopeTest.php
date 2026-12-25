<?php

declare(strict_types=1);

namespace Tests\Feature\Ec;

use App\Modules\Ec\Database\Seeders\DatabaseSeeder;
use App\Modules\Ec\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 演示级多租户范围隔离：默认主租户承载全部种子数据；切换到备用租户后，
 * 店铺/商品/订单/客户列表与详情均不可见主租户记录。生产级强隔离列入后续。
 */
class TenantScopeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::setDefaultConnection('ec');
        if (DB::connection('ec')->table('users')->count() === 0) {
            $this->seed(DatabaseSeeder::class);
        }
    }

    public function test_switch_to_other_tenant_hides_primary_records(): void
    {
        $db = DB::connection('ec');
        $manager = User::query()->where('username', 'manager')->firstOrFail();

        $shop = $db->table('shops')->where('tenant_id', 1)->orderBy('id')->firstOrFail();
        $product = $db->table('products')->where('tenant_id', 1)->orderBy('id')->firstOrFail();
        $order = $db->table('platform_orders')->where('tenant_id', 1)->orderBy('id')->firstOrFail();
        $customer = $db->table('customers')->where('tenant_id', 1)->orderBy('id')->firstOrFail();

        $acting = $this->actingAs($manager, 'ec');

        // 默认主租户：列表可访问
        $acting->get(route('ec.shop.index'))->assertOk();
        $acting->get(route('ec.product.index'))->assertOk();
        $acting->get(route('ec.order.index'))->assertOk();
        $acting->get(route('ec.customer.index'))->assertOk();

        // 主租户下订单/店铺/商品/客户均有数据
        $this->assertGreaterThan(0, $db->table('platform_orders')->where('tenant_id', 1)->count());
        $this->assertGreaterThan(0, $db->table('shops')->where('tenant_id', 1)->count());
        $this->assertGreaterThan(0, $db->table('products')->where('tenant_id', 1)->count());
        $this->assertGreaterThan(0, $db->table('customers')->where('tenant_id', 1)->count());

        // 会话切换到备用租户（tenant 2，无业务数据）
        $this->app['session']->put('ec_tenant_id', 2);

        $acting->get(route('ec.shop.index'))->assertOk()->assertDontSee($shop->code);
        $acting->get(route('ec.product.index'))->assertOk()->assertDontSee($product->name);
        $acting->get(route('ec.order.index'))->assertOk()->assertDontSee($order->order_no);
        $acting->get(route('ec.customer.index'))->assertOk()->assertDontSee($customer->nickname);

        // 跨租户详情访问应被拦截（404）
        $acting->get(route('ec.shop.show', $shop->id))->assertNotFound();
        $acting->get(route('ec.product.show', $product->id))->assertNotFound();
        $acting->get(route('ec.order.show', $order->id))->assertNotFound();
        $acting->get(route('ec.customer.show', $customer->id))->assertNotFound();

        // 切回主租户后详情恢复可访问
        $this->app['session']->put('ec_tenant_id', 1);
        $acting->get(route('ec.shop.show', $shop->id))->assertOk();
        $acting->get(route('ec.order.show', $order->id))->assertOk();
    }

    public function test_admin_can_switch_tenant_from_console(): void
    {
        $admin = User::query()->where('username', 'admin')->firstOrFail();
        $acting = $this->actingAs($admin, 'ec');

        $acting->get(route('ec.console.tenants'))->assertOk()
            ->assertSee('演示主租户')->assertSee('演示备用租户');

        $acting->post(route('ec.console.tenants.switch', 2))->assertRedirect();
        $this->assertSame(2, (int) session('ec_tenant_id'));

        $acting->post(route('ec.console.tenants.switch', 1))->assertRedirect();
        $this->assertSame(1, (int) session('ec_tenant_id'));
    }

    public function test_connector_and_integration_records_are_tenant_scoped(): void
    {
        $db = DB::connection('ec');
        $integration = User::query()->where('username', 'integration')->firstOrFail();
        $acting = $this->actingAs($integration, 'ec');

        $account = $db->table('platform_accounts')->firstOrFail();
        $log = $db->table('platform_api_logs')->firstOrFail();
        $shop = $db->table('shops')->firstOrFail();

        // 主租户可见账号与日志详情
        $acting->get(route('ec.connector.accounts'))->assertOk()->assertSee($account->account_name);
        $acting->get(route('ec.connector.log.show', $log->id))->assertOk();

        // 切换到备用租户（无业务数据）
        $this->app['session']->put('ec_tenant_id', 2);
        $acting->get(route('ec.connector.accounts'))->assertOk()->assertDontSee($account->account_name);
        $acting->get(route('ec.connector.logs'))->assertOk()->assertDontSee($shop->name);
        $acting->get(route('ec.connector.webhooks'))->assertOk();
        $acting->get(route('ec.integration.index'))->assertOk();

        // 跨租户日志详情应被拦截（404）
        $acting->get(route('ec.connector.log.show', $log->id))->assertNotFound();
    }
}