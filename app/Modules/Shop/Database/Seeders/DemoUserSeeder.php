<?php

namespace App\Modules\Shop\Database\Seeders;

use App\Modules\Shop\Models\Post;
use App\Modules\Shop\Models\Role;
use App\Modules\Shop\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * 演示用户：为每个业务角色各建一个账号，统一密码 123456，便于按角色试跑权限。
 *
 * 口径：
 * - 姓名使用与岗位无关的真实人名（张三、王明式），登录账号保留角色码便于演示登录。
 * - 每个演示账号绑定对应岗位；角色由岗位固有对应关系确定（post.role_id），不再独立勾选。
 *
 * super-admin 的演示账号即 admin（账号资料由 RbacSeeder 维护），此处不再重复创建。
 * 本种子可重复执行：按 username 更新资料与密码，并按岗位重置角色归属。
 */
class DemoUserSeeder extends Seeder
{
    public const PASSWORD = '123456';

    /**
     * 登录账号 => [真实姓名, 岗位编码（与角色编码一致）]
     */
    private const DEMOS = [
        'manager' => ['王明', 'manager'],
        'cashier' => ['李华', 'cashier'],
        'sales' => ['张敏', 'sales'],
        'warehouse' => ['赵强', 'warehouse'],
        'purchase' => ['陈静', 'purchase'],
        'finance' => ['刘伟', 'finance'],
        'auditor' => ['杨帆', 'auditor'],
    ];

    public function run(): void
    {
        foreach (self::DEMOS as $username => [$name, $postCode]) {
            $post = Post::where('code', $postCode)->first();

            // 岗位缺失时跳过，避免建出无岗位、无标准角色的账号。
            if (! $post) {
                continue;
            }

            // 角色随岗位确定：优先取岗位绑定的标准角色，回退到同编码角色。
            $role = $post->role_id
                ? Role::find($post->role_id)
                : Role::where('code', $postCode)->first();

            if (! $role) {
                continue;
            }

            $user = User::updateOrCreate(
                ['username' => $username],
                [
                    'name' => $name,
                    'email' => $username . '@demo.local',
                    'phone' => null,
                    'post_id' => $post->id,
                    'status' => 'active',
                    'password' => Hash::make(self::PASSWORD),
                ]
            );

            $user->roles()->sync([$role->id]);
        }
    }
}
