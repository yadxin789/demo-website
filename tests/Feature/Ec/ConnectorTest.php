<?php

declare(strict_types=1);

namespace Tests\Feature\Ec;

use App\Modules\Ec\Database\Seeders\DatabaseSeeder;
use App\Modules\Ec\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ConnectorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::setDefaultConnection('ec');

        if (DB::connection('ec')->table('users')->count() === 0) {
            $this->seed(DatabaseSeeder::class);
        }
    }

    public function test_integration_specialist_can_open_connector_pages(): void
    {
        $user = User::query()->where('username', 'integration')->firstOrFail();

        $this->actingAs($user, 'ec');

        foreach ([
            'ec.connector.accounts', 'ec.connector.logs',
            'ec.connector.webhooks', 'ec.connector.mappings',
        ] as $route) {
            $this->get(route($route))->assertOk();
        }

        $logId = DB::connection('ec')->table('platform_api_logs')->value('id');
        $this->get(route('ec.connector.log.show', $logId))->assertOk();
    }

    public function test_role_without_integration_view_is_blocked(): void
    {
        $analyst = User::query()->whereHas('position', fn ($q) => $q->where('role_code', 'data_analyst'))->firstOrFail();

        $this->actingAs($analyst, 'ec')->get(route('ec.connector.accounts'))->assertRedirect();
    }

    public function test_account_refresh_writes_token_log(): void
    {
        $user = User::query()->where('username', 'integration')->firstOrFail();
        $account = DB::connection('ec')->table('platform_accounts')->firstOrFail();

        $this->actingAs($user, 'ec')
            ->post(route('ec.connector.account.refresh', $account->id))
            ->assertRedirect(route('ec.connector.accounts'));

        $this->assertDatabaseHas('token_refresh_logs', ['account_id' => $account->id, 'result' => 'success']);
    }

    public function test_account_test_verifies_and_writes_api_log(): void
    {
        $db = DB::connection('ec');
        $user = User::query()->where('username', 'integration')->firstOrFail();
        $account = $db->table('platform_accounts')->firstOrFail();
        $logBefore = $db->table('platform_api_logs')->where('adapter', 'authorization')->where('method', 'testAuthorization')->count();

        $this->actingAs($user, 'ec')
            ->post(route('ec.connector.account.test', $account->id))
            ->assertRedirect(route('ec.connector.accounts'));

        $this->assertNotNull($db->table('platform_accounts')->where('id', $account->id)->value('last_verified_at'));
        $this->assertGreaterThan($logBefore, $db->table('platform_api_logs')->where('adapter', 'authorization')->where('method', 'testAuthorization')->count());
    }

    public function test_account_revoke_sets_revoked(): void
    {
        $db = DB::connection('ec');
        $user = User::query()->where('username', 'integration')->firstOrFail();
        $account = $db->table('platform_accounts')->firstOrFail();

        $this->actingAs($user, 'ec')
            ->post(route('ec.connector.account.revoke', $account->id))
            ->assertRedirect(route('ec.connector.accounts'));

        $this->assertDatabaseHas('platform_accounts', ['id' => $account->id, 'auth_status' => 'revoked']);
    }

    public function test_mapping_update_persists(): void
    {
        $db = DB::connection('ec');
        $user = User::query()->where('username', 'integration')->firstOrFail();
        $mapping = $db->table('platform_status_mappings')->firstOrFail();

        $this->actingAs($user, 'ec')
            ->patch(route('ec.connector.mapping.update', $mapping->id), [
                'ec_status' => 'paid', 'remark' => '测试映射调整',
            ])->assertRedirect(route('ec.connector.mappings'));

        $this->assertDatabaseHas('platform_status_mappings', [
            'id' => $mapping->id, 'ec_status' => 'paid', 'remark' => '测试映射调整',
        ]);
    }

    public function test_webhook_events_render(): void
    {
        $user = User::query()->where('username', 'integration')->firstOrFail();
        $this->actingAs($user, 'ec')->get(route('ec.connector.webhooks'))
            ->assertOk()->assertSee('order.paid');
    }

    public function test_status_map_matches_and_falls_back_to_raw(): void
    {
        $db = DB::connection('ec');
        $gateway = app(\App\Modules\Ec\Services\Platform\PlatformGateway::class);
        $mapping = $db->table('platform_status_mappings')->where('domain', 'order')->firstOrFail();

        $this->assertSame($mapping->ec_status, $gateway->mapStatus($mapping->platform_code, 'order', $mapping->platform_status));
        // 未登记的平台状态回退原值，不抛错
        $this->assertSame('not_registered', $gateway->mapStatus($mapping->platform_code, 'order', 'not_registered'));
    }

    public function test_adapter_factory_local_driver_resolves(): void
    {
        $factory = app(\App\Modules\Ec\Services\Platform\AdapterFactory::class);
        $adapter = $factory->make('order');

        $this->assertInstanceOf(\App\Modules\Ec\Contracts\OrderAdapter::class, $adapter);
        $this->assertSame('local', $factory->driver());
        // 演示环境仅注册本地模拟适配器，不产生外网客户端
        $this->assertSame('local', (string) config('ec.adapters.driver', 'local'));
    }
}
