<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 演示账号角色绑定巡检（验收口径见规划书 §12.15）。
 *
 * 每套演示系统的启用账号都必须绑定至少一个有效岗位/业务角色，
 * 否则登录后菜单与工作台会 fail-closed，只剩"未绑定岗位"，无法演示业务场景。
 *
 * 用法：
 *   php artisan demo:role:audit              # 巡检全部五套系统
 *   php artisan demo:role:audit --product=erp
 *
 * 退出码：0 = 全部启用账号均有角色；2 = 存在无角色的启用账号（供 CI / deploy check 卡住）。
 * 只读：本命令不改库；Erp 漏绑账号用 db:seed --class="App\Modules\Erp\Database\Seeders\PositionRoleSeeder" 幂等补齐。
 */
class DemoRoleAuditCommand extends Command
{
    protected $signature = 'demo:role:audit {--product= : 只检查指定产品：erp,pm,shop,mes,hr,ec}';

    protected $description = '巡检六套演示系统的启用账号是否都绑定了有效角色，输出裸奔账号清单';

    /**
     * 各产品角色体系口径。
     *  - kind=spatie：model_has_roles → spatie_roles/roles（erp/hr/mes/pm 兼容）
     *  - kind=shop：role_user → roles（百货零售自有 RBAC）
     *  - active：启用账号的过滤条件（停用 / 软删除账号不计入裸奔）
     *
     * @var array<string, array{kind: string, active: callable, label: string}>
     */
    private array $products = [];

    public function __construct()
    {
        parent::__construct();

        $this->products = [
            'erp' => [
                'label' => '电子制造 ERP',
                'kind' => 'spatie',
                'active' => fn ($q) => $q->where('status', 1),
            ],
            'pm' => [
                'label' => '项目管理 PM',
                'kind' => 'pm',
                'active' => fn ($q) => $q->where('is_active', 1)->whereNull('deleted_at'),
            ],
            'shop' => [
                'label' => '百货零售 Shop',
                'kind' => 'shop',
                'active' => fn ($q) => $q->where('status', 'active'),
            ],
            'mes' => [
                'label' => '智能制造 MES',
                'kind' => 'spatie',
                'active' => fn ($q) => $q->where('status', 'active'),
            ],
            'hr' => [
                'label' => '人事管理 HR',
                'kind' => 'spatie',
                'active' => fn ($q) => $q->where('status', 'active'),
            ],
            'ec' => [
                'label' => '多平台电商统一管理 EC',
                'kind' => 'spatie',
                'active' => fn ($q) => $q->where('status', 'active'),
            ],
        ];
    }

    public function handle(): int
    {
        $only = (string) $this->option('product');
        $targets = $only === '' ? array_keys($this->products) : array_map('trim', explode(',', $only));

        $totalOrphans = [];
        $anyMissing = false;

        foreach ($targets as $code) {
            if (! isset($this->products[$code])) {
                $this->warn("未知产品：{$code}（可选：" . implode('、', array_keys($this->products)) . '）');
                continue;
            }

            $config = $this->products[$code];
            $orphans = $this->auditProduct($code, $config);

            $this->newLine();
            $this->line(sprintf('【%s】%s', $code, $config['label']));

            if ($orphans === []) {
                $this->info('  ✔ 启用账号均已绑定角色');
            } else {
                $anyMissing = true;
                foreach ($orphans as $orphan) {
                    $this->error(sprintf('  ✘ %s（id=%s）未绑定任何角色', $orphan['account'], $orphan['id']));
                    $totalOrphans[] = "{$code}/{$orphan['account']}";
                }
            }
        }

        $this->newLine();
        if ($anyMissing) {
            $this->error('巡检完成：' . count($totalOrphans) . ' 个启用账号无角色 → ' . implode('、', $totalOrphans));

            return self::FAILURE;
        }

        $this->info('巡检完成：全部启用账号均有有效角色。');

        return self::SUCCESS;
    }

    /**
     * @param  array{kind: string, active: callable}  $config
     * @return array<int, array{id: int, account: string}>
     */
    private function auditProduct(string $code, array $config): array
    {
        $db = DB::connection($code);
        $query = $db->table('users');
        ($config['active'])($query);

        $users = $query->select('id', 'username', 'email', 'name')->get();
        $orphans = [];

        foreach ($users as $user) {
            $roles = $this->rolesOf($db, $config['kind'], $user->id);
            if ($roles === []) {
                $account = $user->username ?: ($user->email ?: $user->name);
                $orphans[] = ['id' => $user->id, 'account' => $account];
            }
        }

        return $orphans;
    }

    /**
     * 取某账号在指定产品下的角色名集合。
     *
     * @return array<int, string>
     */
    private function rolesOf($db, string $kind, int $userId): array
    {
        if ($kind === 'shop') {
            return $db->table('role_user')
                ->join('roles', 'roles.id', '=', 'role_user.role_id')
                ->where('role_user.user_id', $userId)
                ->pluck('roles.code')
                ->all();
        }

        if ($kind === 'pm') {
            // 自有 roles 表（role_id 外键）+ spatie 绑定，任一命中即视为已绑角色
            $byRoleId = $db->table('users')
                ->join('roles', 'roles.id', '=', 'users.role_id')
                ->where('users.id', $userId)
                ->pluck('roles.code')
                ->all();

            return array_values(array_unique(array_merge($byRoleId, $this->spatieRoles($db, $userId))));
        }

        return $this->spatieRoles($db, $userId);
    }

    /** @return array<int, string> */
    private function spatieRoles($db, int $userId): array
    {
        $roleTable = $db->getSchemaBuilder()->hasTable('spatie_roles') ? 'spatie_roles' : 'roles';
        if (! $db->getSchemaBuilder()->hasTable($roleTable)) {
            return [];
        }

        return $db->table('model_has_roles')
            ->join($roleTable, "{$roleTable}.id", '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_id', $userId)
            ->pluck("{$roleTable}.name")
            ->all();
    }
}
