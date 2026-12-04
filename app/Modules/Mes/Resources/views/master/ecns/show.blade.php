@extends('mes::layouts.app')

@section('title', 'ECN ' . $ecn->ecn_no)
@section('sub', $ecn->title)

@php
    $me = auth('mes')->user();
    $canCreate = $me && $me->hasPermissionTo('ecn.create', 'mes');
    $canSubmit = $me && $me->hasPermissionTo('ecn.submit', 'mes');
    $canApprove = $me && $me->hasPermissionTo('ecn.approve', 'mes');
    $canApply = $me && $me->hasPermissionTo('ecn.apply', 'mes');
    $isApplicant = (int) $ecn->applicant_id === (int) $me?->id;
    $canManage = $canCreate;
    $statusBadge = ['draft' => 'b-draft', 'reviewing' => 'b-progress', 'approved' => 'b-released', 'applied' => 'b-done', 'rejected' => 'b-bad'];
    $newBom = $bomVersions->firstWhere('ecn_id', $ecn->id);
    $newRouting = $routingVersions->firstWhere('ecn_id', $ecn->id);
@endphp

@section('content')
    @if (session('status'))
        <div class="alert alert-success py-2">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
    @endif

    <div class="mes-card" style="margin-bottom:14px">
        <div style="display:flex; justify-content:space-between; gap:16px; flex-wrap:wrap">
            <div>
                <div style="font-size:13px; color:#6b7a90; margin-bottom:6px">
                    <a href="{{ route('mes.master.ecns.index') }}" style="color:#0d6efd">← 返回 ECN 列表</a>
                </div>
                <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap">
                    <span style="font-size:22px; font-weight:700; font-family:ui-monospace,Consolas,monospace">{{ $ecn->ecn_no }}</span>
                    <span class="mes-badge {{ $statusBadge[$ecn->status] ?? 'b-draft' }}">{{ $ecn->statusLabel() }}</span>
                    <span class="mes-badge b-draft">{{ $ecn->typeLabel() }}</span>
                </div>
                <div style="font-size:16px; font-weight:600; margin-top:8px">{{ $ecn->title }}</div>
                <div style="color:#6b7a90; font-size:13px; margin-top:4px">
                    {{ $ecn->product?->code }} · {{ $ecn->product?->name }} ·
                    @if ($ecn->bom) BOM {{ $ecn->bom->code }} {{ $ecn->bom->version }} @endif
                    @if ($ecn->routing) ｜ 工艺 {{ $ecn->routing->code }} {{ $ecn->routing->version }} @endif
                </div>
            </div>

            <div style="display:flex; gap:8px; align-items:flex-start; flex-wrap:wrap">
                @if ($canSubmit && $ecn->status === 'draft')
                    <form method="post" action="{{ route('mes.master.ecns.submit', $ecn) }}">
                        @csrf
                        <button class="btn btn-sm btn-primary">提交评审</button>
                    </form>
                @endif
                @if ($canApprove && $ecn->status === 'reviewing' && ! $isApplicant)
                    <form method="post" action="{{ route('mes.master.ecns.approve', $ecn) }}">
                        @csrf
                        <button class="btn btn-sm btn-success">审批通过</button>
                    </form>
                    <button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#rejectModal">驳回</button>
                @endif
                @if ($canApprove && $ecn->status === 'reviewing' && $isApplicant)
                    <div style="font-size:12px; color:#b36b00; padding:6px 0">申请人不能审批自己发起的 ECN，请由生产经理审批。</div>
                @endif
                @if ($canApply && $ecn->status === 'approved' && $ecn->effective_at && $ecn->effective_at->isAfter(now()->startOfDay()))
                    <div style="font-size:12px; color:#b36b00; padding:6px 0">计划 {{ $ecn->effective_at->format('Y-m-d') }} 生效，到期后可点生效</div>
                @elseif ($canApply && $ecn->status === 'approved' && ! $isApplicant)
                    <form method="post" action="{{ route('mes.master.ecns.apply', $ecn) }}"
                          onsubmit="return confirm('生效会生成新版本并归档旧版本，确定吗？')">
                        @csrf
                        <button class="btn btn-sm btn-warning">生效</button>
                    </form>
                @endif
                @if ($ecn->status === 'applied')
                    <div style="font-size:13px; color:#227a39; text-align:right">
                        已生效 {{ $ecn->applied_at?->format('Y-m-d H:i') }}
                        @if ($newBom)<div>新 BOM：<a href="{{ route('mes.master.boms.show', $newBom) }}">{{ $newBom->code }} · {{ $newBom->version }}</a></div>@endif
                        @if ($newRouting)<div>新工艺：<a href="{{ route('mes.master.routings.show', $newRouting) }}">{{ $newRouting->code }} · {{ $newRouting->version }}</a></div>@endif
                    </div>
                @endif
                @if ($ecn->status === 'rejected')
                    <div style="font-size:13px; color:#a61e4d; max-width:260px">驳回原因：{{ $ecn->reject_reason }}</div>
                @endif
            </div>
        </div>

        <div style="display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:12px; margin-top:16px; font-size:13px">
            <div><div style="color:#8a97a8">申请人</div>{{ $ecn->applicant?->name ?? '—' }}</div>
            <div><div style="color:#8a97a8">审批人</div>{{ $ecn->approver?->name ?? '—' }}</div>
            <div><div style="color:#8a97a8">计划生效日</div>{{ $ecn->effective_at?->format('Y-m-d') ?? '—' }}</div>
            <div><div style="color:#8a97a8">提交 / 审批</div>{{ $ecn->submitted_at?->format('m-d H:i') ?? '—' }} / {{ $ecn->approved_at?->format('m-d H:i') ?? '—' }}</div>
        </div>

        @if ($ecn->reason || $ecn->change_desc || $ecn->impact_note)
            <div style="margin-top:14px; padding:12px; background:#f6f8fb; border-radius:8px; font-size:13px; line-height:1.8">
                @if ($ecn->reason)<div><b>变更原因：</b>{{ $ecn->reason }}</div>@endif
                @if ($ecn->change_desc)<div><b>变更内容：</b>{{ $ecn->change_desc }}</div>@endif
                @if ($ecn->impact_note)<div><b>影响范围：</b>{{ $ecn->impact_note }}</div>@endif
            </div>
        @endif
    </div>

    <div class="mes-card" style="margin-bottom:14px">
        <div style="font-weight:600; margin-bottom:12px">变更行</div>
        <table class="mes-table">
            <thead>
            <tr>
                <th>对象</th>
                <th>动作</th>
                <th>变更内容</th>
                <th>备注</th>
                <th style="width:70px"></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($ecn->lines as $line)
                <tr>
                    <td>{{ $line->target === 'bom' ? 'BOM 组件' : '工序' }}</td>
                    <td><span class="mes-badge {{ $line->change_type === 'remove' ? 'b-bad' : ($line->change_type === 'add' ? 'b-done' : 'b-progress') }}">{{ $line->changeLabel() }}</span></td>
                    <td style="font-size:13px">
                        @if ($line->target === 'bom')
                            {{ $line->material?->code }} · {{ $line->material?->name }}
                            @if ($line->change_type !== 'remove')
                                <span style="color:#6b7a90">｜用量 {{ rtrim(rtrim(number_format((float) $line->qty_per, 4), '0'), '.') }}，损耗 {{ round((float) $line->loss_rate * 100, 2) }}%</span>
                            @endif
                        @else
                            工序 {{ $line->op_no }} · {{ $line->op_name }}
                            @if ($line->change_type !== 'remove')
                                <span style="color:#6b7a90">｜{{ $line->workCenter?->name ?? '未指定工作中心' }}，{{ $line->std_minutes }} 分钟{{ $line->inspection_required ? '，需检验' : '' }}</span>
                            @endif
                        @endif
                    </td>
                    <td style="font-size:12px; color:#6b7a90">{{ $line->note }}</td>
                    <td>
                        @if ($canManage && $ecn->status !== 'applied')
                            <form method="post" action="{{ route('mes.master.ecns.lines.destroy', [$ecn, $line]) }}"
                                  onsubmit="return confirm('删除这条变更行？')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger py-0 px-2">删</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" style="text-align:center; color:#8a97a8; padding:26px">还没有变更行，用下面的表单登记。</td></tr>
            @endforelse
            </tbody>
        </table>

        @if ($canManage && $ecn->status !== 'applied')
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:18px; margin-top:18px; padding-top:14px; border-top:1px dashed #e2e8f0">
                <div>
                    <div style="font-weight:600; margin-bottom:8px">添加 BOM 变更</div>
                    <form method="post" action="{{ route('mes.master.ecns.bom-lines.store', $ecn) }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-6">
                            <label class="form-label" style="font-size:12px">动作</label>
                            <select name="change_type" class="form-select form-select-sm">
                                <option value="update">修改用量</option>
                                <option value="add">新增组件</option>
                                <option value="remove">删除组件</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label" style="font-size:12px">组件物料</label>
                            <select name="material_id" class="form-select form-select-sm" required>
                                <option value="">请选择</option>
                                @foreach ($components as $c)
                                    <option value="{{ $c->id }}">{{ $c->code }} · {{ $c->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-3">
                            <label class="form-label" style="font-size:12px">单件用量</label>
                            <input name="qty_per" type="number" step="0.0001" min="0.0001" class="form-control form-control-sm">
                        </div>
                        <div class="col-3">
                            <label class="form-label" style="font-size:12px">损耗率</label>
                            <input name="loss_rate" type="number" step="0.0001" min="0" max="1" class="form-control form-control-sm" placeholder="0.02">
                        </div>
                        <div class="col-3">
                            <label class="form-label" style="font-size:12px">行序</label>
                            <input name="seq" type="number" class="form-control form-control-sm">
                        </div>
                        <div class="col-3">
                            <button class="btn btn-sm btn-primary w-100">登记</button>
                        </div>
                    </form>
                </div>
                <div>
                    <div style="font-weight:600; margin-bottom:8px">添加工序变更</div>
                    <form method="post" action="{{ route('mes.master.ecns.routing-lines.store', $ecn) }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-6">
                            <label class="form-label" style="font-size:12px">动作</label>
                            <select name="change_type" class="form-select form-select-sm">
                                <option value="add">新增工序</option>
                                <option value="update">修改工序</option>
                                <option value="remove">删除工序</option>
                            </select>
                        </div>
                        <div class="col-3">
                            <label class="form-label" style="font-size:12px">工序号</label>
                            <input name="op_no" type="number" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-3">
                            <label class="form-label" style="font-size:12px">工序名称</label>
                            <input name="op_name" class="form-control form-control-sm">
                        </div>
                        <div class="col-5">
                            <label class="form-label" style="font-size:12px">工作中心</label>
                            <select name="work_center_id" class="form-select form-select-sm">
                                <option value="">不指定</option>
                                @foreach ($centers as $c)
                                    <option value="{{ $c->id }}">{{ $c->code }} · {{ $c->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-3">
                            <label class="form-label" style="font-size:12px">标准工时（分）</label>
                            <input name="std_minutes" type="number" step="0.1" min="0" class="form-control form-control-sm">
                        </div>
                        <div class="col-2">
                            <label class="form-label" style="font-size:12px">需检验</label>
                            <select name="inspection_required" class="form-select form-select-sm">
                                <option value="0">否</option>
                                <option value="1">是</option>
                            </select>
                        </div>
                        <div class="col-2">
                            <button class="btn btn-sm btn-primary w-100">登记</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>

    <div class="mes-card" style="margin-bottom:14px">
        <div style="font-weight:600; margin-bottom:12px">影响分析（按当前未完工工单估算）</div>
        <div style="display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:12px; font-size:13px">
            <div style="background:#f6f8fb; border-radius:8px; padding:12px">
                <div style="color:#8a97a8">受影响工单</div>
                <div style="font-size:22px; font-weight:700">{{ $impact['orders'] }}</div>
            </div>
            <div style="background:#f6f8fb; border-radius:8px; padding:12px">
                <div style="color:#8a97a8">在制数量</div>
                <div style="font-size:22px; font-weight:700">{{ rtrim(rtrim(number_format($impact['wip_qty'], 3), '0'), '.') }}</div>
            </div>
            <div style="background:#f6f8fb; border-radius:8px; padding:12px">
                <div style="color:#8a97a8">待执行工序</div>
                <div style="font-size:22px; font-weight:700">{{ $impact['pending_ops'] }}</div>
            </div>
            <div style="background:#f6f8fb; border-radius:8px; padding:12px">
                <div style="color:#8a97a8">变更行</div>
                <div style="font-size:22px; font-weight:700">{{ $impact['bom_changes'] + $impact['routing_changes'] }}</div>
                <div style="color:#8a97a8; font-size:12px">BOM {{ $impact['bom_changes'] }} / 工序 {{ $impact['routing_changes'] }}</div>
            </div>
        </div>
        @if (!empty($impact['order_nos']))
            <div style="margin-top:10px; font-size:12px; color:#6b7a90">涉及工单：{{ implode('、', $impact['order_nos']) }}{{ $impact['orders'] > 6 ? ' 等' : '' }}</div>
        @endif
    </div>

    <div class="mes-card">
        <div style="font-weight:600; margin-bottom:12px">版本历史 · {{ $ecn->product?->name }}</div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:18px">
            <div>
                <div style="font-size:13px; color:#6b7a90; margin-bottom:6px">BOM</div>
                <table class="mes-table">
                    <thead><tr><th>编码</th><th>版本</th><th>生效区间</th><th>状态</th></tr></thead>
                    <tbody>
                    @forelse ($bomVersions as $v)
                        <tr>
                            <td style="font-family:ui-monospace,Consolas,monospace; font-size:12px">
                                <a href="{{ route('mes.master.boms.show', $v) }}" style="color:#0d6efd">{{ $v->code }}</a>
                            </td>
                            <td>{{ $v->version }}</td>
                            <td style="font-size:12px">{{ $v->effective_from?->format('Y-m-d') ?? '—' }} ~ {{ $v->effective_to?->format('Y-m-d') ?? '—' }}</td>
                            <td><span class="mes-badge {{ $v->status === 'active' ? 'b-done' : 'b-draft' }}">{{ $v->status === 'active' ? '当前生效' : '历史' }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" style="color:#8a97a8">无</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div>
                <div style="font-size:13px; color:#6b7a90; margin-bottom:6px">工艺路线</div>
                <table class="mes-table">
                    <thead><tr><th>编码</th><th>版本</th><th>生效区间</th><th>状态</th></tr></thead>
                    <tbody>
                    @forelse ($routingVersions as $v)
                        <tr>
                            <td style="font-family:ui-monospace,Consolas,monospace; font-size:12px">
                                <a href="{{ route('mes.master.routings.show', $v) }}" style="color:#0d6efd">{{ $v->code }}</a>
                            </td>
                            <td>{{ $v->version }}</td>
                            <td style="font-size:12px">{{ $v->effective_from?->format('Y-m-d') ?? '—' }} ~ {{ $v->effective_to?->format('Y-m-d') ?? '—' }}</td>
                            <td><span class="mes-badge {{ $v->status === 'active' ? 'b-done' : 'b-draft' }}">{{ $v->status === 'active' ? '当前生效' : '历史' }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" style="color:#8a97a8">无</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="modal fade" id="rejectModal" tabindex="-1">
        <div class="modal-dialog">
            <form class="modal-content" method="post" action="{{ route('mes.master.ecns.reject', $ecn) }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">驳回 ECN</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label">驳回原因</label>
                    <textarea name="reject_reason" class="form-control" rows="3" required></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">取消</button>
                    <button class="btn btn-danger">确认驳回</button>
                </div>
            </form>
        </div>
    </div>
@endsection
