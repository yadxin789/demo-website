<?php

declare(strict_types=1);

namespace App\Modules\Ec\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    public const ROLES = [
        'system_admin' => '系统管理员',
        'operation_manager' => '运营主管',
        'shop_operator' => '店铺运营',
        'product_specialist' => '商品专员',
        'integration_specialist' => '平台接入专员',
        'customer_service' => '客服专员',
        'warehouse_manager' => '仓储主管',
        'fulfillment_clerk' => '履约专员',
        'finance_staff' => '财务专员',
        'data_analyst' => '数据分析员',
        'auditor' => '审计员',
    ];

    private const GRANTS = [
        'system_admin' => [
            'dashboard.view',
            'system.user.manage', 'system.role.manage', 'system.position.manage',
            'system.department.manage', 'system.audit.view', 'system.parameter.manage',
            'platform.view', 'platform.manage',
            'shared.notification', 'shared.chat', 'shared.ai', 'shared.profile',
        ],
        'operation_manager' => [
            'dashboard.view', 'platform.view', 'shop.view', 'shop.manage', 'product.view',
            'product.publish', 'order.view', 'customer.view', 'report.view', 'integration.view',
            'currency.view', 'purchase.view', 'promotion.view', 'approval.view', 'approval.process',
            'shared.notification', 'shared.chat', 'shared.ai', 'shared.profile',
        ],
        'shop_operator' => [
            'dashboard.view', 'shop.view', 'shop.manage', 'product.view',
            'product.listing.manage', 'product.publish', 'order.view', 'customer.view',
            'shared.notification', 'shared.chat', 'shared.ai', 'shared.profile',
        ],
        'product_specialist' => [
            'dashboard.view', 'product.view', 'product.master.manage', 'report.view',
            'promotion.view', 'promotion.manage',
            'shared.notification', 'shared.chat', 'shared.ai', 'shared.profile',
        ],
        'integration_specialist' => [
            'dashboard.view', 'platform.view', 'platform.manage', 'shop.view',
            'credential.view', 'credential.manage', 'integration.view', 'integration.sync',
            'inventory.sync.view', 'shared.notification', 'shared.chat', 'shared.ai', 'shared.profile',
        ],
        'customer_service' => [
            'dashboard.view', 'order.view', 'aftersale.view', 'aftersale.process',
            'customer.view', 'customer.manage', 'shared.notification', 'shared.chat', 'shared.ai', 'shared.profile',
        ],
        'warehouse_manager' => [
            'dashboard.view', 'order.view', 'inventory.view', 'inventory.document.manage',
            'inventory.sync.view', 'report.view', 'purchase.view', 'purchase.manage', 'batch.view',
            'packing.view', 'packing.manage',
            'shared.notification', 'shared.chat', 'shared.ai', 'shared.profile',
        ],
        'fulfillment_clerk' => [
            'dashboard.view', 'order.view', 'order.ship', 'inventory.view',
            'inventory.document.manage', 'batch.view', 'packing.view', 'packing.manage',
            'shared.notification', 'shared.chat', 'shared.ai', 'shared.profile',
        ],
        'finance_staff' => [
            'dashboard.view', 'order.view', 'aftersale.view', 'finance.view',
            'currency.view', 'currency.manage', 'purchase.view',
            'shared.notification', 'shared.chat', 'shared.ai', 'shared.profile',
        ],
        'data_analyst' => [
            'dashboard.view', 'report.view', 'product.view', 'order.view', 'inventory.view',
            'customer.view', 'finance.view', 'currency.view', 'purchase.view', 'promotion.view',
            'batch.view', 'packing.view',
            'shared.notification', 'shared.chat', 'shared.ai', 'shared.profile',
        ],
        'auditor' => [
            'dashboard.view', 'system.audit.view',
            'shared.notification', 'shared.chat', 'shared.ai', 'shared.profile',
        ],
    ];

    public function run(): void
    {
        $original = DB::getDefaultConnection();
        DB::setDefaultConnection('ec');

        try {
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            foreach (self::ROLES as $name => $label) {
                Role::findOrCreate($name, 'ec');
            }

            foreach (self::GRANTS as $role => $permissions) {
                Role::findByName($role, 'ec')->syncPermissions($permissions);
            }
        } finally {
            DB::setDefaultConnection($original);
        }
    }
}
