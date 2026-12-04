<?php

declare(strict_types=1);

namespace App\Modules\Mes\Database\Seeders;

use App\Modules\Mes\Models\Department;
use App\Modules\Mes\Models\Factory;
use App\Modules\Mes\Models\Position;
use App\Modules\Mes\Models\ProductionLine;
use App\Modules\Mes\Models\User;
use App\Modules\Mes\Models\Workshop;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * MES 演示账号：18 个新岗位账号 + 2 个历史账号（qc / eq）。
 *
 * 用户名 = 中文姓名；密码 123456 仅用于演示 Seeder。
 * 历史 qc/eq 保留数据，映射到当前岗位角色并默认启用。
 */
class UserSeeder extends Seeder
{
    /** 内部标识 => [中文姓名, 邮箱, 工号, 部门, 岗位 code, 角色, 工位] */
    private const USERS = [
        'admin' => ['王建国', 'admin@admin.com', 'JG-0001', '信息部', 'SYS_ADMIN', 'admin', null],
        'pm' => ['赵强', 'zhaoqiang@demo.com', 'JG-0002', '生产中心', 'PROD_MGR', 'production_manager', null],
        'plan' => ['周敏', 'zhoumin@demo.com', 'JG-0003', '计划部', 'PLANNER', 'planner', null],
        'mc' => ['孙倩', 'sunqian@demo.com', 'JG-0004', '计划部', 'MATERIAL_PLANNER', 'material_planner', null],
        'lead' => ['陈刚', 'chengang@demo.com', 'JG-0005', '一号车间 A 班', 'LEADER', 'leader', null],
        'op1' => ['刘洋', 'liuyang@demo.com', 'JG-0006', '一号车间 A 班', 'OPERATOR', 'operator', null],
        'op2' => ['何静', 'hejing@demo.com', 'JG-0007', '一号车间 A 班', 'OPERATOR', 'operator', null],
        'wh' => ['吴刚', 'wugang@demo.com', 'JG-0008', '生产中心', 'WAREHOUSE', 'warehouse', null],
        'pe' => ['林峰', 'linfeng@demo.com', 'JG-0009', '生产中心', 'PE', 'process_engineer', null],
        'me' => ['王磊', 'wanglei@demo.com', 'JG-0010', '设备部', 'ME', 'equipment_engineer', null],
        'mt' => ['郑凯', 'zhengkai@demo.com', 'JG-0011', '设备部', 'MT', 'maintenance_tech', null],
        'qm' => ['高雅', 'gaoya@demo.com', 'JG-0012', '品质部', 'QM', 'quality_manager', null],
        'qe' => ['徐蕾', 'xulei@demo.com', 'JG-0013', '品质部', 'QE', 'quality_engineer', null],
        'iqc' => ['李婷', 'liting@demo.com', 'JG-0014', '品质部', 'IQC', 'inspector', 'IQC'],
        'ipqc' => ['周航', 'zhouhang@demo.com', 'JG-0015', '品质部', 'IPQC', 'inspector', 'IPQC'],
        'oqc' => ['马晓', 'maxiao@demo.com', 'JG-0016', '品质部', 'OQC', 'inspector', 'OQC'],
        'dcc' => ['许文', 'xuwen@demo.com', 'JG-0017', '品质部', 'DCC', 'document_controller', null],
        'cal' => ['范宁', 'fanning@demo.com', 'JG-0018', '品质部', 'CAL', 'calibration_tech', null],
    ];

    /** 现场角色挂到 SMT 车间 A1 线；其余只挂工厂 */
    private const SHOP_FLOOR = ['lead', 'op1', 'op2'];

    public function run(): void
    {
        $original = DB::getDefaultConnection();
        DB::setDefaultConnection('mes');

        try {
            $this->seedUsers();
        } finally {
            DB::setDefaultConnection($original);
        }
    }

    private function seedUsers(): void
    {
        $factoryId = Factory::query()->where('code', 'FAC-SZ')->value('id')
            ?? Factory::query()->where('code', 'SZ')->value('id');
        $workshopId = Workshop::query()->where('code', 'WS-SZ-01')->value('id')
            ?? Workshop::query()->where('code', 'SMT-A')->value('id');
        $lineId = ProductionLine::query()->where('code', 'LN-SMT')->value('id')
            ?? ProductionLine::query()->where('code', 'SMT-A1')->value('id');
        $departmentIds = Department::query()->pluck('id', 'name');
        $positionIds = Position::query()->pluck('id', 'code');

        foreach (self::USERS as $login => [$displayName, $email, $employeeNo, $department, $positionCode, $role, $station]) {
            /** @var User $user */
            $user = User::query()->updateOrCreate(
                ['username' => $displayName],
                [
                    'name' => $displayName,
                    'email' => $email,
                    'employee_no' => $employeeNo,
                    'team' => $department,
                    'department_id' => $departmentIds[$department] ?? null,
                    'position_id' => $positionIds[$positionCode] ?? null,
                    'primary_role' => $role,
                    'factory_id' => $factoryId,
                    'workshop_id' => in_array($login, self::SHOP_FLOOR, true) ? $workshopId : null,
                    'line_id' => in_array($login, self::SHOP_FLOOR, true) ? $lineId : null,
                    'station' => $station,
                    'password' => '123456',
                    'status' => 'active',
                ]
            );

            // 多角色示例：班组长同时具备操作员角色，可顶岗报工；其余账号保持单角色
            $extraRoles = ['lead' => ['operator']][$login] ?? [];
            $user->syncRoles(array_values(array_unique(array_merge([$role], $extraRoles))));
        }

        // 旧账号保留历史数据；演示环境要求全部启用，并映射到当前岗位角色，避免遗留角色名。
        foreach ([
            '李娜' => ['lina@demo.com', 'inspector'],
            '王涛' => ['wangtao@demo.com', 'equipment_engineer'],
        ] as $name => [$email, $role]) {
            $legacy = User::query()->where('username', $name)->first();

            if ($legacy) {
                $legacy->update([
                    'name' => $name,
                    'email' => $email,
                    'status' => 'active',
                    'primary_role' => $role,
                ]);
                $legacy->syncRoles([$role]);
            }
        }
    }
}
