@extends('mes::layouts.app')

@section('title', '后台 · 系统必备基础数据')
@section('sub', '查看 MES 演示库中主数据、组织和生产记录的规模；维护入口对应各业务管理页')

@section('content')
    @php
        $links = [
            '物料' => 'mes.master.materials.index',
            'BOM' => 'mes.master.boms.index',
            '工艺路线' => 'mes.master.routings.index',
            '工作中心' => 'mes.master.work-centers.index',
            '班次' => 'mes.master.shifts.index',
            '工单' => 'mes.work-orders.index',
            '设备' => 'mes.equipment.index',
            '检验单' => 'mes.quality.inspections.index',
            '账号' => 'mes.system.users.index',
            '岗位' => 'mes.system.positions.index',
            '部门' => 'mes.system.departments.index',
        ];
    @endphp

    <div class="mes-kpis">
        @foreach ($counts as $label => $count)
            <div class="mes-kpi">
                <div class="lbl">{{ $label }}</div>
                <div class="num">{{ $count }}</div>
                <div class="hint">
                    @isset($links[$label])
                        <a href="{{ route($links[$label]) }}">查看</a>
                    @else
                        条记录
                    @endisset
                </div>
            </div>
        @endforeach
    </div>

    <div class="mes-card mt-3">
        <div style="font-weight:600; margin-bottom:8px">基础数据检查说明</div>
        <div class="text-muted small">
            工单下达通常依赖物料、BOM、工艺路线、工作中心和班次；设备保养依赖设备台账；质检单依赖检验模板和不良原因。当前页面为只读概览，主数据新增与修改请进入对应业务管理页。
        </div>
    </div>
@endsection
