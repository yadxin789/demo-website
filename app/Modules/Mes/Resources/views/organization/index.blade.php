@extends('mes::layouts.app')

@section('title', '多工厂 / 多车间组织')
@section('sub', '工厂 → 车间 → 产线三级组织 · 组织视角数据隔离')

@php
    $statusMap = ['active' => ['b-done', '启用'], 'disabled' => ['b-bad', '停用']];
@endphp

@section('content')
    @if ($errors->any())
        <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
    @endif

    <div class="mes-kpis">
        <div class="mes-kpi">
            <div class="lbl">组织节点</div>
            <div class="num">{{ $totals['factories'] }}<small>厂</small> {{ $totals['workshops'] }}<small>车间</small></div>
            <div class="hint">{{ $totals['lines'] }} 条产线 · {{ $totals['centers'] }} 个工作中心</div>
        </div>
        <div class="mes-kpi ok">
            <div class="lbl">当前视角工作中心</div>
            <div class="num">{{ $scopeStats['centers'] }}</div>
            <div class="hint">{{ $orgLabel ?? app(\App\Modules\Mes\Services\OrgScope::class)->label() }}</div>
        </div>
        <div class="mes-kpi orange">
            <div class="lbl">范围内在制工单</div>
            <div class="num">{{ $scopeStats['open_orders'] }}</div>
            <div class="hint">已下达 + 生产中</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">范围内设备 / 待检</div>
            <div class="num">{{ $scopeStats['equipments'] }}<small>台</small></div>
            <div class="hint">待检 {{ $scopeStats['pending_inspections'] }} 张</div>
        </div>
    </div>

    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:12px">
            <div>
                <div style="font-weight:600">组织树与范围 KPI</div>
                <div style="font-size:12px; color:#8593a8; margin-top:3px">
                    点「切到此视角」后，工单、WIP、设备、检验页面按该组织过滤；工作中心归属到产线。
                </div>
            </div>
            @if ($canManage)
                <div style="display:flex; gap:8px; flex-wrap:wrap">
                    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#factoryModal" onclick="fillFactory(null)">+ 工厂</button>
                    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#workshopModal" onclick="fillWorkshop(null)">+ 车间</button>
                    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#lineModal" onclick="fillLine(null)">+ 产线</button>
                </div>
            @endif
        </div>

        @forelse ($factories as $fac)
            @php $fs = $statusMap[$fac->status] ?? ['b-draft', $fac->status]; @endphp
            <div style="border:1px solid #e4ebf3; border-radius:10px; padding:12px 14px; margin-bottom:12px">
                <div class="org-node" style="justify-content:space-between; border-bottom:1px dashed #e4ebf3; padding-bottom:9px">
                    <div style="display:flex; align-items:center; gap:9px; flex-wrap:wrap">
                        <span class="mes-badge b-progress"><i class="fa-solid fa-building"></i> 工厂</span>
                        <b>{{ $fac->name }}</b>
                        <span class="code">{{ $fac->code }}</span>
                        <span class="mes-badge {{ $fs[0] }}">{{ $fs[1] }}</span>
                        <span style="font-size:12px; color:#8593a8">
                            {{ $fac->workshops->count() }} 车间 · {{ $fac->line_count }} 产线 · {{ $fac->center_count }} 工作中心
                            · 在制 {{ $fac->open_orders }} 单 · 设备 {{ $fac->equipment_count }} 台
                        </span>
                    </div>
                    <div style="display:flex; gap:6px; flex-wrap:wrap">
                        <form method="post" action="{{ route('mes.organization.switch') }}">
                            @csrf
                            <input type="hidden" name="scope" value="factory:{{ $fac->id }}">
                            <button class="btn btn-sm btn-outline-primary py-0 px-2">切到此视角</button>
                        </form>
                        @if ($canManage)
                            <button class="btn btn-sm btn-outline-secondary py-0 px-2" data-bs-toggle="modal" data-bs-target="#factoryModal"
                                    onclick="fillFactory({{ Js::from(['id' => $fac->id, 'code' => $fac->code, 'name' => $fac->name, 'address' => $fac->address, 'manager' => $fac->manager, 'status' => $fac->status]) }})">编辑</button>
                            <form method="post" action="{{ route('mes.organization.toggle', ['type' => 'factory', 'id' => $fac->id]) }}">
                                @csrf
                                <button class="btn btn-sm btn-outline-secondary py-0 px-2">{{ $fac->status === 'active' ? '停用' : '启用' }}</button>
                            </form>
                        @endif
                    </div>
                </div>

                @forelse ($fac->workshops as $ws)
                    @php $wsStatus = $statusMap[$ws->status] ?? ['b-draft', $ws->status]; @endphp
                    <div class="org-tree-line" style="margin-top:11px">
                        <div class="org-node" style="justify-content:space-between">
                            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap">
                                <span class="mes-badge b-released">车间</span>
                                <b>{{ $ws->name }}</b>
                                <span class="code">{{ $ws->code }}</span>
                                <span class="mes-badge {{ $wsStatus[0] }}">{{ $wsStatus[1] }}</span>
                                <span style="font-size:12px; color:#8593a8">
                                    {{ $ws->lines->count() }} 产线 · {{ $ws->center_count }} 工作中心 · 在制 {{ $ws->open_orders }} 单
                                </span>
                            </div>
                            <div style="display:flex; gap:6px; flex-wrap:wrap">
                                <form method="post" action="{{ route('mes.organization.switch') }}">
                                    @csrf
                                    <input type="hidden" name="scope" value="workshop:{{ $ws->id }}">
                                    <button class="btn btn-sm btn-outline-primary py-0 px-2">切到此视角</button>
                                </form>
                                @if ($canManage)
                                    <button class="btn btn-sm btn-outline-secondary py-0 px-2" data-bs-toggle="modal" data-bs-target="#workshopModal"
                                            onclick="fillWorkshop({{ Js::from(['id' => $ws->id, 'factory_id' => $ws->factory_id, 'code' => $ws->code, 'name' => $ws->name, 'manager' => $ws->manager, 'status' => $ws->status]) }})">编辑</button>
                                    <form method="post" action="{{ route('mes.organization.toggle', ['type' => 'workshop', 'id' => $ws->id]) }}">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-secondary py-0 px-2">{{ $ws->status === 'active' ? '停用' : '启用' }}</button>
                                    </form>
                                @endif
                            </div>
                        </div>

                        @forelse ($ws->lines as $ln)
                            @php $lnStatus = $statusMap[$ln->status] ?? ['b-draft', $ln->status]; @endphp
                            <div class="org-tree-line" style="margin-top:8px; background:#f8fbff; border-radius:7px; padding:7px 10px">
                                <div class="org-node" style="justify-content:space-between">
                                    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap">
                                        <span class="mes-badge b-draft">产线</span>
                                        <b>{{ $ln->name }}</b>
                                        <span class="code">{{ $ln->code }}</span>
                                        <span class="mes-badge {{ $lnStatus[0] }}">{{ $lnStatus[1] }}</span>
                                        <span style="font-size:12px; color:#8593a8">
                                            {{ $ln->center_count }} 工作中心 · 产能 {{ $ln->capacity }} 分钟/日 · 在制 {{ $ln->open_orders }} 单
                                        </span>
                                    </div>
                                    <div style="display:flex; gap:6px; flex-wrap:wrap">
                                        <form method="post" action="{{ route('mes.organization.switch') }}">
                                            @csrf
                                            <input type="hidden" name="scope" value="line:{{ $ln->id }}">
                                            <button class="btn btn-sm btn-outline-primary py-0 px-2">切到此视角</button>
                                        </form>
                                        @if ($canManage)
                                            <button class="btn btn-sm btn-outline-secondary py-0 px-2" data-bs-toggle="modal" data-bs-target="#lineModal"
                                                    onclick="fillLine({{ Js::from(['id' => $ln->id, 'workshop_id' => $ln->workshop_id, 'code' => $ln->code, 'name' => $ln->name, 'capacity' => $ln->capacity, 'status' => $ln->status]) }})">编辑</button>
                                            <form method="post" action="{{ route('mes.organization.toggle', ['type' => 'line', 'id' => $ln->id]) }}">
                                                @csrf
                                                <button class="btn btn-sm btn-outline-secondary py-0 px-2">{{ $ln->status === 'active' ? '停用' : '启用' }}</button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                                <div style="display:flex; gap:6px; flex-wrap:wrap; margin:5px 0 0 8px">
                                    @forelse ($ln->workCenters as $wc)
                                        <span class="mes-badge b-progress" title="{{ $wc->name }}">
                                            {{ $wc->code }} · {{ $wc->name }}
                                        </span>
                                    @empty
                                        <span style="font-size:12px; color:#c0392b">该产线还没有工作中心，去下方「工作中心归属」分配。</span>
                                    @endforelse
                                </div>
                            </div>
                        @empty
                            <div style="font-size:12px; color:#c0392b; margin:6px 0 0 8px">该车间还没有产线。</div>
                        @endforelse
                    </div>
                @empty
                    <div style="font-size:12px; color:#c0392b; margin-top:8px">该工厂还没有车间。</div>
                @endforelse
            </div>
        @empty
            <div class="mes-empty">还没有工厂，先新增一条。</div>
        @endforelse
    </div>

    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:10px">
            <div>
                <div style="font-weight:600">工作中心归属</div>
                <div style="font-size:12px; color:#8593a8; margin-top:3px">把工作中心挂到产线后，工厂 / 车间自动继承；WIP 与设备按此隔离。</div>
            </div>
            <span class="mes-badge b-draft">{{ $centers->count() }} 个工作中心</span>
        </div>
        <table class="mes-table">
            <thead>
            <tr>
                <th>编码</th>
                <th>工作中心</th>
                <th>工厂 / 车间</th>
                <th>当前产线</th>
                <th>日产能</th>
                <th style="width:360px">归属调整</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($centers as $wc)
                <tr>
                    <td style="font-family:ui-monospace,Consolas,monospace">{{ $wc->code }}</td>
                    <td>{{ $wc->name }}</td>
                    <td style="font-size:12px; color:#6b7a90">
                        {{ $wc->factory?->name ?? '未分配' }} / {{ $wc->line?->workshop?->name ?? '未分配' }}
                    </td>
                    <td>{{ $wc->line?->name ?? '未分配' }}</td>
                    <td class="num">{{ $wc->daily_capacity }}</td>
                    <td>
                        @if ($canManage)
                            <form method="post" action="{{ route('mes.organization.centers.assign', $wc) }}" style="display:flex; gap:7px; align-items:center">
                                @csrf
                                <select name="line_id" class="form-select form-select-sm" style="min-width:210px" required>
                                    @foreach ($lines as $ln)
                                        <option value="{{ $ln->id }}" @selected($wc->line_id === $ln->id)>{{ $ln->workshop?->name }} · {{ $ln->name }}</option>
                                    @endforeach
                                </select>
                                <button class="btn btn-sm btn-outline-primary py-0 px-2">保存</button>
                            </form>
                        @else
                            <span style="font-size:12px; color:#8593a8">只读</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    @if ($canManage)
        <div class="modal fade" id="factoryModal" tabindex="-1">
            <div class="modal-dialog"><form class="modal-content" method="post" id="factoryForm">
                @csrf
                <input type="hidden" name="_method" value="POST" id="factoryMethod">
                <div class="modal-header"><h5 class="modal-title" id="factoryTitle">新增工厂</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-6"><label class="form-label">编码</label><input name="code" class="form-control" required placeholder="FAC-XXX"></div>
                        <div class="col-6"><label class="form-label">名称</label><input name="name" class="form-control" required></div>
                        <div class="col-12"><label class="form-label">地址</label><input name="address" class="form-control"></div>
                        <div class="col-6"><label class="form-label">负责人</label><input name="manager" class="form-control"></div>
                        <div class="col-6"><label class="form-label">状态</label><select name="status" class="form-select"><option value="active">启用</option><option value="disabled">停用</option></select></div>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">取消</button><button class="btn btn-primary">保存</button></div>
            </form></div>
        </div>

        <div class="modal fade" id="workshopModal" tabindex="-1">
            <div class="modal-dialog"><form class="modal-content" method="post" id="workshopForm">
                @csrf
                <input type="hidden" name="_method" value="POST" id="workshopMethod">
                <div class="modal-header"><h5 class="modal-title" id="workshopTitle">新增车间</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12"><label class="form-label">所属工厂</label><select name="factory_id" class="form-select" required>@foreach ($factoryOptions as $f)<option value="{{ $f->id }}">{{ $f->name }}</option>@endforeach</select></div>
                        <div class="col-6"><label class="form-label">编码</label><input name="code" class="form-control" required placeholder="WS-XXX"></div>
                        <div class="col-6"><label class="form-label">名称</label><input name="name" class="form-control" required></div>
                        <div class="col-6"><label class="form-label">负责人</label><input name="manager" class="form-control"></div>
                        <div class="col-6"><label class="form-label">状态</label><select name="status" class="form-select"><option value="active">启用</option><option value="disabled">停用</option></select></div>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">取消</button><button class="btn btn-primary">保存</button></div>
            </form></div>
        </div>

        <div class="modal fade" id="lineModal" tabindex="-1">
            <div class="modal-dialog"><form class="modal-content" method="post" id="lineForm">
                @csrf
                <input type="hidden" name="_method" value="POST" id="lineMethod">
                <div class="modal-header"><h5 class="modal-title" id="lineTitle">新增产线</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12"><label class="form-label">所属车间</label><select name="workshop_id" class="form-select" required>@foreach ($workshops as $w)<option value="{{ $w->id }}">{{ $w->factory?->name }} · {{ $w->name }}</option>@endforeach</select></div>
                        <div class="col-6"><label class="form-label">编码</label><input name="code" class="form-control" required placeholder="LN-XXX"></div>
                        <div class="col-6"><label class="form-label">名称</label><input name="name" class="form-control" required></div>
                        <div class="col-6"><label class="form-label">日产能（分钟，可空）</label><input name="capacity" type="number" min="1" class="form-control"></div>
                        <div class="col-6"><label class="form-label">状态</label><select name="status" class="form-select"><option value="active">启用</option><option value="disabled">停用</option></select></div>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">取消</button><button class="btn btn-primary">保存</button></div>
            </form></div>
        </div>
    @endif
@endsection

@push('scripts')
<script>
function fillFactory(f) {
    const form = document.getElementById('factoryForm');
    form.reset();
    document.getElementById('factoryMethod').value = f ? 'PUT' : 'POST';
    form.action = f ? '/mes/organization/factories/' + f.id : "{{ route('mes.organization.factories.store') }}";
    document.getElementById('factoryTitle').textContent = f ? '编辑工厂 · ' + f.code : '新增工厂';
    if (!f) return;
    form.querySelector('[name=code]').value = f.code;
    form.querySelector('[name=name]').value = f.name;
    form.querySelector('[name=address]').value = f.address || '';
    form.querySelector('[name=manager]').value = f.manager || '';
    form.querySelector('[name=status]').value = f.status;
}
function fillWorkshop(w) {
    const form = document.getElementById('workshopForm');
    form.reset();
    document.getElementById('workshopMethod').value = w ? 'PUT' : 'POST';
    form.action = w ? '/mes/organization/workshops/' + w.id : "{{ route('mes.organization.workshops.store') }}";
    document.getElementById('workshopTitle').textContent = w ? '编辑车间 · ' + w.code : '新增车间';
    if (!w) return;
    form.querySelector('[name=factory_id]').value = w.factory_id;
    form.querySelector('[name=code]').value = w.code;
    form.querySelector('[name=name]').value = w.name;
    form.querySelector('[name=manager]').value = w.manager || '';
    form.querySelector('[name=status]').value = w.status;
}
function fillLine(l) {
    const form = document.getElementById('lineForm');
    form.reset();
    document.getElementById('lineMethod').value = l ? 'PUT' : 'POST';
    form.action = l ? '/mes/organization/lines/' + l.id : "{{ route('mes.organization.lines.store') }}";
    document.getElementById('lineTitle').textContent = l ? '编辑产线 · ' + l.code : '新增产线';
    if (!l) return;
    form.querySelector('[name=workshop_id]').value = l.workshop_id;
    form.querySelector('[name=code]').value = l.code;
    form.querySelector('[name=name]').value = l.name;
    form.querySelector('[name=capacity]').value = l.capacity || '';
    form.querySelector('[name=status]').value = l.status;
}
</script>
@endpush
