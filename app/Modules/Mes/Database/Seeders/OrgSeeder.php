<?php

declare(strict_types=1);

namespace App\Modules\Mes\Database\Seeders;

use App\Modules\Mes\Models\Department;
use App\Modules\Mes\Models\Factory;
use App\Modules\Mes\Models\Position;
use App\Modules\Mes\Models\ProductionLine;
use App\Modules\Mes\Models\Workshop;
use Illuminate\Database\Seeder;

/**
 * MES 组织架构种子（Sprint 1）。
 *
 * 7 个部门 + 1 工厂/1 车间/1 产线 + 30 个 HR 岗位。
 * 岗位与 MES 角色是多对一：一个岗位一个默认角色，一个人可多角色。
 * 幂等：按 code 更新，旧 5 个岗位先补 code 再复用，避免重复。
 */
class OrgSeeder extends Seeder
{
    /** 厂级部门：[名称, 排序] */
    private const ROOTS = [
        ['生产中心', 10],
        ['品质部', 20],
        ['设备部', 30],
        ['计划部', 40],
        ['信息部', 50],
    ];

    /** 子部门：[上级名称, 名称, 排序] */
    private const CHILDREN = [
        ['生产中心', '一号车间 A 班', 11],
        ['生产中心', 'SMT 车间', 12],
    ];

    /**
     * 30 个 HR 岗位：[code, 名称, 部门, 默认角色, 是否登录 MES, 汇报对象 code]
     */
    private const POSITIONS = [
        ['PROD_MGR', '生产经理', '生产中心', 'production_manager', true, null],
        ['PLANNER', '生产计划员', '计划部', 'planner', true, 'PROD_MGR'],
        ['MATERIAL_PLANNER', '物控/齐套员', '计划部', 'material_planner', true, 'PLANNER'],
        ['LEADER', '班组长', '一号车间 A 班', 'leader', true, 'PROD_MGR'],
        ['OPERATOR', '操作员/多能工', '一号车间 A 班', 'operator', true, 'LEADER'],
        ['WAREHOUSE', '物料员/仓管', '生产中心', 'warehouse', true, 'MATERIAL_PLANNER'],
        ['PROD_STAT', '生产统计员', '计划部', null, false, 'PLANNER'],
        ['PE', 'PE 工艺工程师', '生产中心', 'process_engineer', true, 'PROD_MGR'],
        ['ME', 'ME 设备工程师', '设备部', 'equipment_engineer', true, 'PROD_MGR'],
        ['TE', 'TE 测试工程师', '生产中心', 'process_engineer', true, 'PE'],
        ['IE', 'IE 工业工程师', '生产中心', 'process_engineer', true, 'PE'],
        ['QE', 'QE 质量工程师', '品质部', 'quality_engineer', true, 'QM'],
        ['IQC', 'IQC 检验员', '品质部', 'inspector', true, 'QE'],
        ['IPQC', 'IPQC 检验员', '品质部', 'inspector', true, 'QE'],
        ['OQC', 'OQC 检验员', '品质部', 'inspector', true, 'QE'],
        ['CAL', '计量/校准工程师', '品质部', 'calibration_tech', true, 'QM'],
        ['DCC', 'DCC 文控', '品质部', 'document_controller', true, 'QM'],
        ['MT', '设备维护技术员', '设备部', 'maintenance_tech', true, 'ME'],
        ['PLANT_DIR', '生产总监/厂长', '生产中心', null, false, null],
        ['WORKSHOP_MGR', '车间主任', '生产中心', 'production_manager', true, 'PROD_MGR'],
        ['NPI', 'NPI 工程师', '生产中心', null, false, 'PE'],
        ['TOOLING', '工装夹具工程师', '生产中心', 'process_engineer', true, 'PE'],
        ['SQE', 'SQE 供应商质量工程师', '品质部', null, false, 'QM'],
        ['QM', '质量经理/QM', '品质部', 'quality_manager', true, 'PLANT_DIR'],
        ['EHS', '厂务/EHS', '设备部', null, false, 'ME'],
        ['HR', 'HR/培训专员', '信息部', null, false, null],
        ['SYS_ADMIN', 'IT/MES 管理员', '信息部', 'admin', true, null],
        ['COST', '成本会计', '计划部', null, false, 'PLANNER'],
        ['BUYER', '采购/供应商管理', '计划部', null, false, 'PLANNER'],
        ['LEAN', '持续改善/Lean', '生产中心', null, false, 'PROD_MGR'],
    ];

    /** 旧岗位名 => 新 code（复用旧记录，不重复建） */
    private const LEGACY_CODE_MAP = [
        '系统管理员' => 'SYS_ADMIN',
        '生产计划员' => 'PLANNER',
        '班组长' => 'LEADER',
        '质检员' => 'IQC',
        '设备工程师' => 'ME',
    ];

    public function run(): void
    {
        $byName = [];

        foreach (self::ROOTS as [$name, $sort]) {
            $byName[$name] = Department::query()->updateOrCreate(
                ['name' => $name, 'parent_id' => null],
                ['sort' => $sort, 'status' => 'active']
            );
        }

        foreach (self::CHILDREN as [$parent, $name, $sort]) {
            $byName[$name] = Department::query()->updateOrCreate(
                ['name' => $name, 'parent_id' => $byName[$parent]->id],
                ['sort' => $sort, 'status' => 'active']
            );
        }

        // 组织层级：优先复用既有 FAC-SZ（历史工单挂在该厂），避免再造一个空工厂
        $factory = Factory::query()->where('code', 'FAC-SZ')->first()
            ?? Factory::query()->where('code', 'SZ')->first();

        if ($factory) {
            $factory->update(['name' => '深圳一厂', 'status' => 'active']);
        } else {
            $factory = Factory::query()->create([
                'code' => 'FAC-SZ', 'name' => '深圳一厂', 'status' => 'active', 'sort' => 10,
            ]);
        }

        $workshop = Workshop::query()->updateOrCreate(
            ['code' => 'SMT-A'],
            ['factory_id' => $factory->id, 'name' => 'SMT 车间', 'status' => 'active', 'sort' => 10]
        );
        ProductionLine::query()->updateOrCreate(
            ['code' => 'SMT-A1'],
            ['workshop_id' => $workshop->id, 'name' => 'SMT 一线', 'capacity' => 1200, 'status' => 'active', 'sort' => 10]
        );

        // 旧岗位先补 code，后续按 code 复用
        foreach (self::LEGACY_CODE_MAP as $legacyName => $code) {
            Position::query()
                ->where('name', $legacyName)
                ->whereNull('code')
                ->update(['code' => $code]);
        }

        $positionIds = [];
        foreach (self::POSITIONS as [$code, $name, $department, $role, $mesEnabled]) {
            $position = Position::query()->updateOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'department_id' => $byName[$department]->id,
                    'default_role' => $role,
                    'mes_enabled' => $mesEnabled,
                    'status' => 'active',
                ]
            );
            $positionIds[$code] = $position->id;
        }

        // 第二遍补汇报关系，避免父岗位尚未创建
        foreach (self::POSITIONS as [$code, , , , , $reportsTo]) {
            if ($reportsTo === null || ! isset($positionIds[$reportsTo])) {
                continue;
            }

            Position::query()
                ->whereKey($positionIds[$code])
                ->update(['reports_to_position_id' => $positionIds[$reportsTo]]);
        }
    }
}
