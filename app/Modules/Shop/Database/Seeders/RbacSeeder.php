<?php

namespace App\Modules\Shop\Database\Seeders;

use App\Modules\Shop\Models\Permission;
use App\Modules\Shop\Models\Post;
use App\Modules\Shop\Models\Role;
use App\Modules\Shop\Models\Status;
use App\Modules\Shop\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * 权限与角色种子（后台 / 前台边界版）。
 *
 * 后台域 admin.*：系统管理员专属，不含任何前台业务操作权限。
 * 共享域 shared.*：全员可见的通用功能，不计入业务范围。
 * 前台业务域：按岗位互斥授权，除共享功能外业务范围不重叠。
 *
 * 角色目录：
 * - super-admin 超级管理员：后台管理 + 技术直通
 * - manager    店长：门店经营看板只读
 * - cashier    收银员：POS 收银、当班订单、交班
 * - sales      销售员：销售订单跟进、销售退货、客户档案只读
 * - warehouse  仓管员：库存台账、上架调拨、盘点、报废、收货入库
 * - purchase   采购员：采购订单、采购退货、供应商档案只读
 * - finance    财务会计：对账、结账、费用、账龄与财务报表
 * - auditor    审计员：审计日志与报表只读
 */
class RbacSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            // ===== 后台域 =====
            ['admin.user.manage', '用户管理', 'admin', 'button'],
            ['admin.role.manage', '角色管理', 'admin', 'button'],
            ['admin.post.manage', '岗位管理', 'admin', 'button'],
            ['admin.status.manage', '状态管理', 'admin', 'button'],
            ['admin.master.manage', '基础数据维护', 'admin', 'menu'],
            ['admin.pos-config.manage', '收银台与小票模板配置', 'admin', 'menu'],
            ['admin.ai.setup', 'AI 开通引导与设置', 'admin', 'menu'],
            ['admin.payment.setup', '微信/支付宝开通引导设置', 'admin', 'menu'],
            ['admin.monitor.view', '运维监控（调度/队列/自动化记录）', 'admin', 'menu'],
            ['admin.db.backup', '数据库备份', 'admin', 'menu'],
            ['admin.db.restore', '数据库恢复', 'admin', 'button'],
            ['admin.db.purge', '垃圾数据清理', 'admin', 'button'],

            // ===== 共享域 =====
            ['shared.notification', '通知消息', 'shared', 'menu'],
            ['shared.chat', '群聊/私聊', 'shared', 'menu'],

            // ===== 前台业务域 =====
            ['dashboard.view', '岗位工作台', 'dashboard', 'menu'],

            ['pos.view', 'POS 收银台操作', 'pos', 'menu'],
            ['pos.session.close', '交班结账', 'pos', 'button'],
            ['pos.order.view.own', '当班订单查看', 'pos', 'menu'],
            ['pos.price.adjust', 'POS 行内改价', 'pos', 'button'],

            ['sales.order.view', '销售订单查看', 'sales', 'menu'],
            ['sales.return.manage', '销售退货处理', 'sales', 'menu'],
            ['sales.customer.view', '客户档案（流程内只读）', 'sales', 'button'],

            ['warehouse.view', '仓储台账查看', 'warehouse', 'menu'],
            ['warehouse.putaway', '上架/调拨', 'warehouse', 'button'],
            ['warehouse.count', '盘点', 'warehouse', 'button'],
            ['warehouse.scrap', '报废', 'warehouse', 'button'],

            ['purchase.order.view', '采购订单查看', 'purchase', 'menu'],
            ['purchase.order.manage', '采购订单编制', 'purchase', 'button'],
            ['purchase.return.manage', '采购退货处理', 'purchase', 'menu'],
            ['purchase.supplier.view', '供应商档案（流程内只读）', 'purchase', 'button'],

            ['finance.view', '财务会计业务', 'finance', 'menu'],
            ['finance.report', '财务报表/毛利存货估值', 'finance', 'menu'],

            ['report.view', '报表中心只读', 'report', 'menu'],
            ['audit.view', '审计日志只读', 'audit', 'menu'],
        ];

        $permissionIds = [];
        $catalogCodes = [];
        foreach ($permissions as [$code, $name, $module, $type]) {
            $permissionIds[$code] = Permission::updateOrCreate(
                ['code' => $code],
                ['name' => $name, 'module' => $module, 'type' => $type]
            )->id;
            $catalogCodes[] = $code;
        }

        // 清理已不在目录中的旧权限码（演示库可重复种子）。
        Permission::whereNotIn('code', $catalogCodes)->delete();

        $shared = ['shared.notification', 'shared.chat'];

        $roleCatalog = [
            'super-admin' => [
                'name' => '超级管理员',
                'description' => '后台管理与技术直通，不承担前台业务单据操作；仅持有后台/共享域权限',
                'permissions' => array_values(array_intersect(
                    array_keys($permissionIds),
                    array_merge(
                        array_filter(array_keys($permissionIds), fn ($c) => str_starts_with($c, 'admin.') || str_starts_with($c, 'shared.')),
                        ['dashboard.view', 'audit.view']
                    )
                )),
            ],
            'manager' => [
                'name' => '店长',
                'description' => '门店经营看板只读，不进入各岗位单据编辑',
                'permissions' => array_merge(['dashboard.view', 'report.view'], $shared),
            ],
            'cashier' => [
                'name' => '收银员',
                'description' => 'POS 收银、当班订单与交班结账',
                'permissions' => array_merge(
                    ['dashboard.view', 'pos.view', 'pos.session.close', 'pos.order.view.own', 'pos.price.adjust'],
                    $shared
                ),
            ],
            'sales' => [
                'name' => '销售员',
                'description' => '销售订单跟进、销售退货与客户档案只读',
                'permissions' => array_merge(
                    ['dashboard.view', 'sales.order.view', 'sales.return.manage', 'sales.customer.view'],
                    $shared
                ),
            ],
            'warehouse' => [
                'name' => '仓管员',
                'description' => '库存台账、上架调拨、盘点、报废与收货入库',
                'permissions' => array_merge(
                    ['dashboard.view', 'warehouse.view', 'warehouse.putaway', 'warehouse.count', 'warehouse.scrap'],
                    $shared
                ),
            ],
            'purchase' => [
                'name' => '采购员',
                'description' => '采购订单、采购退货与供应商档案只读；不做库存出入库',
                'permissions' => array_merge(
                    ['dashboard.view', 'purchase.order.view', 'purchase.order.manage', 'purchase.return.manage', 'purchase.supplier.view'],
                    $shared
                ),
            ],
            'finance' => [
                'name' => '财务会计',
                'description' => '对账、结账、费用、账龄与财务报表',
                'permissions' => array_merge(
                    ['dashboard.view', 'finance.view', 'finance.report', 'report.view'],
                    $shared
                ),
            ],
            'auditor' => [
                'name' => '审计员',
                'description' => '审计日志与报表只读，不接触业务录入与后台配置',
                'permissions' => array_merge(['dashboard.view', 'audit.view', 'report.view'], $shared),
            ],
        ];

        foreach ($roleCatalog as $code => $definition) {
            $role = Role::updateOrCreate(
                ['code' => $code],
                ['name' => $definition['name'], 'description' => $definition['description']]
            );

            $role->permissions()->sync(array_map(
                fn (string $permissionCode) => $permissionIds[$permissionCode],
                $definition['permissions']
            ));
        }

        // ===== 岗位字典（组织编制）：岗位与标准角色一一对应，选岗即定角色 =====
        $roleIdByCode = Role::pluck('id', 'code');

        $postCatalog = [
            'system-admin' => ['系统管理员', '后台管理与技术支持', 10, 'super-admin'],
            'manager' => ['店长', '门店经营看板只读', 20, 'manager'],
            'cashier' => ['收银员', 'POS 收银与当班订单', 30, 'cashier'],
            'sales' => ['销售员', '销售跟进与退货处理', 40, 'sales'],
            'warehouse' => ['仓管员', '库存台账、上架、盘点与报废', 50, 'warehouse'],
            'purchase' => ['采购员', '采购订单与供应商跟踪', 60, 'purchase'],
            'finance' => ['财务会计', '对账、结账、费用与报表', 70, 'finance'],
            'auditor' => ['审计员', '审计日志与报表只读监督', 80, 'auditor'],
        ];

        $postIds = [];
        foreach ($postCatalog as $code => [$name, $description, $sortOrder, $roleCode]) {
            $postIds[$code] = Post::updateOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'description' => $description,
                    'sort_order' => $sortOrder,
                    'status' => 'active',
                    'role_id' => $roleIdByCode[$roleCode] ?? null,
                ]
            )->id;
        }

        // ===== 通用状态字典 =====
        $statusCatalog = [
            ['user', 'active', '启用', 10],
            ['user', 'inactive', '停用', 20],
        ];
        foreach ($statusCatalog as [$group, $code, $name, $sortOrder]) {
            Status::updateOrCreate(
                ['group' => $group, 'code' => $code],
                ['name' => $name, 'description' => null, 'sort_order' => $sortOrder, 'status' => 'active']
            );
        }

        $admin = User::updateOrCreate(
            ['username' => 'admin'],
            [
                'name' => '陈悦家',
                'email' => 'admin@shop.demo',
                'post_id' => $postIds['system-admin'] ?? null,
                'phone' => null,
                'status' => 'active',
                'password' => Hash::make('123456'),
            ]
        );
        $admin->roles()->sync([Role::where('code', 'super-admin')->value('id')]);
    }
}
