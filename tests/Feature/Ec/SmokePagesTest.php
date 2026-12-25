<?php

declare(strict_types=1);

namespace Tests\Feature\Ec;

use App\Modules\Ec\Database\Seeders\DatabaseSeeder;
use App\Modules\Ec\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SmokePagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::setDefaultConnection('ec');
        if (DB::connection('ec')->table('users')->count() === 0) {
            $this->seed(DatabaseSeeder::class);
        }
    }

    private function visit(string $username, array $routes): void
    {
        $user = User::query()->where('username', $username)->firstOrFail();
        foreach ($routes as $route) {
            $this->actingAs($user, 'ec')->get(route($route))->assertOk($route);
        }
    }

    public function test_all_new_pages_render(): void
    {
        $this->visit('admin', ['ec.dashboard', 'ec.console.tenants', 'ec.platform.index', 'ec.platform.guides']);
        $this->visit('manager', ['ec.dashboard', 'ec.platform.index', 'ec.shop.index', 'ec.product.index', 'ec.order.index', 'ec.customer.index', 'ec.report.sales', 'ec.integration.index', 'ec.currency.index', 'ec.supplier.index', 'ec.promotion.index', 'ec.approval.index']);
        $this->visit('shopop', ['ec.dashboard', 'ec.shop.index', 'ec.product.index', 'ec.order.index', 'ec.customer.index']);
        $this->visit('product', ['ec.dashboard', 'ec.product.index', 'ec.report.sales', 'ec.promotion.index']);
        $this->visit('integration', ['ec.dashboard', 'ec.platform.index', 'ec.platform.guides', 'ec.shop.index', 'ec.connector.accounts', 'ec.connector.logs', 'ec.connector.webhooks', 'ec.connector.mappings', 'ec.integration.index', 'ec.inventory.syncLogs']);
        $this->visit('service', ['ec.dashboard', 'ec.order.index', 'ec.aftersale.index', 'ec.customer.index', 'ec.customer.groups']);
        $this->visit('warehouse', ['ec.dashboard', 'ec.order.index', 'ec.inventory.index', 'ec.inventory.adjust', 'ec.inventory.document.index', 'ec.inventory.warehouses', 'ec.inventory.syncLogs', 'ec.report.sales', 'ec.supplier.index', 'ec.request.index', 'ec.po.index', 'ec.batch.index', 'ec.packing.index']);
        $this->visit('fulfillment', ['ec.dashboard', 'ec.order.index', 'ec.inventory.index', 'ec.inventory.adjust', 'ec.batch.index', 'ec.packing.index']);
        $this->visit('finance', ['ec.dashboard', 'ec.order.index', 'ec.aftersale.index', 'ec.finance.transactions', 'ec.currency.index', 'ec.supplier.index']);
        $this->visit('analyst', ['ec.dashboard', 'ec.report.sales', 'ec.product.index', 'ec.order.index', 'ec.inventory.index', 'ec.customer.index', 'ec.finance.transactions', 'ec.currency.index', 'ec.supplier.index', 'ec.promotion.index', 'ec.batch.index', 'ec.packing.index']);
        $this->visit('auditor', ['ec.dashboard']);
    }

    public function test_tenant_overview_shows_scope_counts(): void
    {
        $admin = User::query()->where('username', 'admin')->firstOrFail();
        $this->actingAs($admin, 'ec')->get(route('ec.console.tenants'))
            ->assertOk()->assertSee('演示主租户')->assertSee('演示备用租户');
    }
}
