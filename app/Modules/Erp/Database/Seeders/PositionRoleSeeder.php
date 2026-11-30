<?php

declare(strict_types=1);

namespace App\Modules\Erp\Database\Seeders;

use App\Modules\Erp\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Models\Role;

/**
 * 岗位角色兜底 Seeder（幂等，可在旧库重复重放）。
 *
 * 背景：演示账号在 DemoUserSeeder 建号、NavigationRoleSeeder 按姓名显式绑角色；
 * 本 Seeder 是最后一道兜底——按 positions.role_names 把漏绑 / 旧库账号补齐到岗位角色，
 * 避免"登录后侧栏与工作台 fail-closed，只剩『未绑定岗位』"。
 *
 * 模型口径：auth provider 注册的是 {@see User}（Models 命名空间薄继承类），
 * spatie 绑定行的 model_type 必须与该类一致；历史代码曾用 Organization\User 写入，
 * 造成同一账号两套 model_type、登录态读不到角色。本 Seeder 先把同一 model_id 下
 * 其它 model_type 的角色合并归一到 provider 模型，再做补齐。
 *
 * 规则：
 *  - 只追加缺失角色，不删除已有角色（保留迁移期旧兼容角色与白名单留档）；
 *  - 有岗位：按岗位 role_names 交集现有角色补齐；
 *  - 无岗位但持旧角色：按 navigation.legacy_role_map 折算到新岗位角色；
 *  - 无岗位无角色：兜底综合岗 role_support_staff；
 *  - 演示管理员 admin 叠加总经理岗，可翻全部业务数据；
 *  - 跑完仍无角色的账号列出告警，供 demo:role:audit 验收。
 *
 * 幂等：重复执行不产生重复绑定、不丢已有角色。
 */
class PositionRoleSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $connection = DB::connection('erp');
        $modelType = (new User())->getMorphClass();

        $this->normalizeModelType($connection, $modelType);

        $existing = Role::on('erp')->pluck('name')->all();
        $positions = \App\Modules\Erp\Models\Organization\Position::query()->get()->keyBy('id');
        $legacyMap = (array) config('navigation.legacy_role_map', []);
        $fallback = in_array('role_support_staff', $existing, true) ? 'role_support_staff' : null;

        $fixed = 0;
        $orphans = [];

        foreach (User::query()->where('status', 1)->get() as $user) {
            $current = $user->getRoleNames()->all();
            $wanted = [];

            $position = $positions->get($user->position_id);
            if ($position) {
                $wanted = $this->roleNames($position->role_names);
            } else {
                // 无岗位：把旧角色名折算到对应的新岗位角色（兼容历史库）
                foreach ($current as $role) {
                    $target = $legacyMap[$role] ?? null;
                    if ($target !== null) {
                        $wanted[] = $target;
                    }
                }
            }

            $wanted = array_values(array_intersect($wanted, $existing));
            $missing = array_values(array_diff($wanted, $current));

            if ($missing !== []) {
                $user->assignRole($missing);
                $fixed++;
            }

            $after = array_values(array_unique(array_merge($current, $missing)));

            // 兜底：启用账号既无岗位角色、也折算不出有效角色 → 综合岗
            if ($after === [] && $fallback !== null) {
                $user->assignRole([$fallback]);
                $after = [$fallback];
                $fixed++;
            }

            if ($after === []) {
                $orphans[] = $user->username ?: $user->email;
            }
        }

        // 演示管理员：system_admin 岗位数据范围是 none（系统管理员不参与业务），
        // 演示时客户/订单详情会被行级范围过滤成 404。额外叠加总经理岗，
        // 让演示管理员既能做系统配置，也能翻全部业务数据（不覆盖 system_admin）。
        if (in_array('role_gm', $existing, true)) {
            foreach (User::query()->where('username', 'admin')->get() as $user) {
                $roles = $user->getRoleNames()->all();
                if (in_array('system_admin', $roles, true) && ! in_array('role_gm', $roles, true)) {
                    $user->assignRole('role_gm');
                    $fixed++;
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->command?->info("岗位角色兜底：补齐 {$fixed} 个账号");

        if ($orphans !== []) {
            $this->command?->warn('仍无角色的启用账号：' . implode('、', $orphans));
        }
    }

    /**
     * 把同一 model_id 下分散在不同 model_type 的角色合并到 provider 模型类型，
     * 消除"两套绑定行、登录态读不到历史角色"的脏数据。
     */
    private function normalizeModelType($connection, string $modelType): void
    {
        $pivot = 'model_has_roles';
        if (! $connection->getSchemaBuilder()->hasTable($pivot)) {
            return;
        }

        $byModel = [];
        foreach ($connection->table($pivot)->get(['role_id', 'model_id', 'model_type']) as $row) {
            $byModel[$row->model_id][$row->role_id] = true;
        }

        foreach ($byModel as $modelId => $roleIds) {
            $connection->table($pivot)->where('model_id', $modelId)->delete();
            foreach (array_keys($roleIds) as $roleId) {
                $connection->table($pivot)->insert([
                    'role_id' => $roleId,
                    'model_type' => $modelType,
                    'model_id' => $modelId,
                ]);
            }
        }
    }

    /** role_names 可能是 JSON 数组、逗号串或单值 */
    private function roleNames(mixed $raw): array
    {
        if (is_array($raw)) {
            return array_values(array_filter(array_map('trim', $raw)));
        }

        $text = trim((string) $raw);
        if ($text === '') {
            return [];
        }

        $decoded = json_decode($text, true);
        if (is_array($decoded)) {
            return array_values(array_filter(array_map('trim', $decoded)));
        }

        return array_values(array_filter(array_map('trim', explode(',', $text))));
    }
}
