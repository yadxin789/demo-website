<?php

declare(strict_types=1);

namespace App\Modules\Ec\Database\Seeders;

use App\Modules\Ec\Models\Position;
use App\Modules\Ec\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoUserSeeder extends Seeder
{
    private const USERS = [
        ['admin', '王建国', 'admin@ec.demo', 'system_admin'],
        ['manager', '赵岚', 'manager@ec.demo', 'operation_manager'],
        ['shopop', '孙倩', 'shopop@ec.demo', 'shop_operator'],
        ['product', '林峰', 'product@ec.demo', 'product_specialist'],
        ['integration', '周凯', 'integration@ec.demo', 'integration_specialist'],
        ['service', '陈静', 'service@ec.demo', 'customer_service'],
        ['warehouse', '吴刚', 'warehouse@ec.demo', 'warehouse_manager'],
        ['fulfillment', '刘洋', 'fulfillment@ec.demo', 'fulfillment_clerk'],
        ['finance', '黄敏', 'finance@ec.demo', 'finance_staff'],
        ['analyst', '徐磊', 'analyst@ec.demo', 'data_analyst'],
        ['auditor', '郑安', 'auditor@ec.demo', 'auditor'],
    ];

    public function run(): void
    {
        $original = DB::getDefaultConnection();
        DB::setDefaultConnection('ec');

        try {
            foreach (self::USERS as [$username, $name, $email, $positionCode]) {
                $position = Position::query()->where('code', $positionCode)->firstOrFail();

                /** @var User $user */
                $user = User::query()->updateOrCreate(
                    ['username' => $username],
                    [
                        'name' => $name,
                        'email' => $email,
                        'department_id' => $position->department_id,
                        'position_id' => $position->id,
                        'password' => '123456',
                        'status' => 'active',
                    ]
                );

                // 角色由岗位派生：不允许脱离岗位单独勾选业务角色。
                $user->syncRoles([$position->role_code]);
            }
        } finally {
            DB::setDefaultConnection($original);
        }
    }
}
