<?php

declare(strict_types=1);

namespace App\Modules\Ec\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    public const PERMISSIONS = [
        'shared.notification' => '消息通知',
        'shared.chat' => '站内聊天室',
        'shared.ai' => 'AI 助手',
        'shared.profile' => '个人资料',
        'dashboard.view' => '岗位工作台',
        'platform.view' => '平台档案查看',
        'platform.manage' => '平台档案维护',
        'shop.view' => '店铺档案查看',
        'shop.manage' => '店铺档案维护',
        'credential.view' => '店铺凭证查看',
        'credential.manage' => '店铺凭证维护',
        'product.view' => '商品查看',
        'product.master.manage' => '商品主数据维护',
        'product.listing.manage' => '店铺商品与映射维护',
        'product.publish' => '上架/下架与发布状态',
        'order.view' => '订单查看',
        'order.ship' => '履约发货操作',
        'aftersale.view' => '售后查看',
        'aftersale.process' => '售后处理',
        'inventory.view' => '库存查看',
        'inventory.document.manage' => '库存单据处理',
        'inventory.sync.view' => '库存同步日志查看',
        'customer.view' => '客户查看',
        'customer.manage' => '客户分组与资料维护',
        'finance.view' => '财务台账查看',
        'report.view' => '经营报表只读',
        'integration.view' => '集成同步查看',
        'integration.sync' => '触发本地同步',
        'system.user.manage' => '用户管理',
        'system.role.manage' => '角色权限管理',
        'system.position.manage' => '岗位管理',
        'system.department.manage' => '部门管理',
        'system.audit.view' => '审计日志只读',
        'system.parameter.manage' => '参数与备份管理',
        'currency.view' => '币种汇率查看',
        'currency.manage' => '币种汇率维护',
        'purchase.view' => '采购补货查看',
        'purchase.manage' => '采购补货维护',
        'promotion.view' => '促销规则查看',
        'promotion.manage' => '促销规则维护',
        'batch.view' => '批次库位查看',
        'packing.view' => '打包台查看',
        'packing.manage' => '打包台操作',
        'approval.view' => '审批查看',
        'approval.process' => '审批处理',
    ];

    public function run(): void
    {
        $original = DB::getDefaultConnection();
        DB::setDefaultConnection('ec');

        try {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            foreach (array_keys(self::PERMISSIONS) as $name) {
                Permission::findOrCreate($name, 'ec');
            }
        } finally {
            DB::setDefaultConnection($original);
        }
    }
}
