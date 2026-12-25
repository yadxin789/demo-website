<?php

declare(strict_types=1);

namespace App\Modules\Ec\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * P2 演示租户：默认租户承载全部历史演示数据；备用租户用于演示范围隔离口径。
 * 幂等：tenants 表已有数据则整体跳过。
 */
class TenantSeeder extends Seeder
{
    public function run(): void
    {
        $original = DB::getDefaultConnection();
        DB::setDefaultConnection('ec');

        try {
            $db = DB::connection('ec');
            if ($db->table('tenants')->count() > 0) {
                return;
            }

            $db->table('tenants')->insert([
                ['code' => 'default', 'name' => '演示主租户', 'contact' => '运营管理员', 'plan' => 'standard', 'status' => 'active', 'remark' => '承载现有全部演示店铺/商品/订单', 'created_at' => now(), 'updated_at' => now()],
                ['code' => 'demo-2', 'name' => '演示备用租户', 'contact' => '预留联系人', 'plan' => 'trial', 'status' => 'active', 'remark' => '用于演示多租户数据范围，暂无业务数据', 'created_at' => now(), 'updated_at' => now()],
            ]);
        } finally {
            DB::setDefaultConnection($original);
        }
    }
}
