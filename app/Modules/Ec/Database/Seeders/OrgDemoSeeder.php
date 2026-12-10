<?php

declare(strict_types=1);

namespace App\Modules\Ec\Database\Seeders;

use App\Modules\Ec\Models\Department;
use App\Modules\Ec\Models\Position;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OrgDemoSeeder extends Seeder
{
    private const DEPARTMENTS = [
        'INFO' => ['信息部', 10],
        'OPS' => ['运营中心', 20],
        'SHOP_OPS' => ['店铺运营部', 30],
        'PRODUCT' => ['商品部', 40],
        'INTEG' => ['集成运营部', 50],
        'CS' => ['客服部', 60],
        'WH' => ['仓储部', 70],
        'FIN' => ['财务部', 80],
        'BI' => ['数据分析部', 90],
        'AUDIT' => ['审计合规部', 100],
    ];

    private const POSITIONS = [
        ['system_admin', '系统管理员', 'INFO', '只做用户、角色、岗位、部门、审计、参数与备份'],
        ['operation_manager', '运营主管', 'OPS', '平台店铺 oversight、商品发布、订单与客户查看、报表与集成查看'],
        ['shop_operator', '店铺运营', 'SHOP_OPS', '店铺档案、商品映射、上架状态、订单与客户查看'],
        ['product_specialist', '商品专员', 'PRODUCT', '品牌、分类、SPU、SKU、图片等商品主数据维护'],
        ['integration_specialist', '平台接入专员', 'INTEG', '平台档案、店铺凭证、授权状态、同步任务与库存同步日志'],
        ['customer_service', '客服专员', 'CS', '订单查看、售后受理与处理、客户资料与分组维护'],
        ['warehouse_manager', '仓储主管', 'WH', '库存台账、仓库、库存单据与流水、库存预警、库存同步日志'],
        ['fulfillment_clerk', '履约专员', 'WH', '订单履约发货、出库单据处理、库存查看'],
        ['finance_staff', '财务专员', 'FIN', '财务流水、店铺对账、平台结算查看与订单售后财务上下文'],
        ['data_analyst', '数据分析员', 'BI', '经营报表与商品、订单、库存、客户、财务只读分析'],
        ['auditor', '审计员', 'AUDIT', '审计日志与操作记录只读'],
    ];

    public function run(): void
    {
        $original = DB::getDefaultConnection();
        DB::setDefaultConnection('ec');

        try {
            $departments = [];
            foreach (self::DEPARTMENTS as $code => [$name, $sort]) {
                $departments[$code] = Department::query()->updateOrCreate(
                    ['code' => $code],
                    ['name' => $name, 'sort' => $sort, 'status' => 'active']
                );
            }

            foreach (self::POSITIONS as [$code, $name, $departmentCode, $description]) {
                Position::query()->updateOrCreate(
                    ['code' => $code],
                    [
                        'name' => $name,
                        'department_id' => $departments[$departmentCode]->id,
                        'role_code' => $code,
                        'description' => $description,
                        'status' => 'active',
                    ]
                );
            }
        } finally {
            DB::setDefaultConnection($original);
        }
    }
}
