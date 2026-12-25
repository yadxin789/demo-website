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

    public function test_adapter_factory_local_driver_resolves(): void
    {
        $factory = app(\App\Modules\Ec\Services\Platform\AdapterFactory::class);
        $adapter = $factory->make('order');

        $this->assertInstanceOf(\App\Modules\Ec\Contracts\OrderAdapter::class, $adapter);
        $this->assertSame('local', $factory->driver());
    }
}
