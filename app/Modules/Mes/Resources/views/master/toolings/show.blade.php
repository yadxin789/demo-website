@extends('mes::layouts.app')

@section('title', $tooling->code . ' · ' . $tooling->name)
@section('sub', '工装量具档案｜寿命、校准、保养与履历')

@php
    $me = auth('mes')->user();
    $canManage = $me && $me->hasPermissionTo('tooling.manage', 'mes');
    $statusClass = ['active' => 'b-done', 'expired' => 'b-bad', 'scrapped' => 'b-draft'];
    $pct = $tooling->lifePercent();
    $dueState = $tooling->dueState();
@endphp

@section('content')
    <div class="d-flex align-items-center mb-3">
        <a href="{{ route('mes.master.toolings.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="fa-solid fa-arrow-left me-1"></i>返回台账
        </a>
    </div>

    <div class="mes-card" style="margin-bottom:14px">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:16px; flex-wrap:wrap">
            <div>
                <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap">
                    <div style="font-size:22px; font-weight:700; font-family:ui-monospace,Consolas,monospace">{{ $tooling->code }}</div>
                    <div style="font-size:18px; font-weight:600; color:#16233f">{{ $tooling->name }}</div>
                    <span class="mes-badge {{ $tooling->category === 'gauge' ? 'b-released' : 'b-progress' }}">{{ $tooling->categoryLabel() }}</span>
                    <span class="mes-badge {{ $statusClass[$tooling->status] ?? 'b-draft' }}">{{ $tooling->statusLabel() }}</span>
                </div>
                <div style="font-size:13px; color:#6b7a90; margin-top:8px">
                    {{ $tooling->spec ?: '未填规格' }}
                    · {{ $tooling->workCenter?->code ?? '未指定工作中心' }}
                    · 位置 {{ $tooling->location ?: '—' }}
                    · 保管人 {{ $tooling->keeper ?: '—' }}
                    @if ($tooling->certificate_no)
                        · 证书 {{ $tooling->certificate_no }}
                    @endif
                </div>
                @if ($tooling->remark)
                    <div style="margin-top:6px; font-size:12px; color:#8a97a8">{{ $tooling->remark }}</div>
                @endif
            </div>
            @if ($canManage)
                <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editToolingModal">改资料</button>
            @endif
        </div>
    </div>

    <div class="row g-3" style="margin-bottom:14px">
        <div class="col-md-4">
            <div class="mes-card" style="height:100%">
                <div style="font-size:12px; color:#8a97a8">寿命</div>
                @if ($pct === null)
                    <div style="font-size:20px; font-weight:600; color:#8a97a8; margin-top:4px">不按寿命管理</div>
                    <div style="font-size:12px; color:#8a97a8; margin-top:4px">适合量具；按校准周期管理</div>
                @else
                    <div style="font-size:24px; font-weight:700; margin-top:4px; color:{{ $pct >= 100 ? '#e03131' : ($pct >= 80 ? '#b36b00' : '#16233f') }}">{{ $pct }}%</div>
                    <div style="height:9px; background:#eef2f8; border-radius:6px; overflow:hidden; margin:8px 0">
                        <div style="height:100%; width:{{ min(100, $pct) }}%; background:{{ $pct >= 100 ? '#e03131' : ($pct >= 80 ? '#ff8a2b' : '#1677b8') }}"></div>
                    </div>
                    <div style="font-size:12px; color:#6b7a90">已用 {{ $tooling->life_used }} / {{ $tooling->life_limit }} {{ $tooling->life_unit === 'days' ? '天' : '模次' }}</div>
                @endif
            </div>
        </div>
        <div class="col-md-4">
            <div class="mes-card" style="height:100%; {{ $dueState === 'overdue' ? 'border-left:4px solid #e03131' : '' }}">
                <div style="font-size:12px; color:#8a97a8">校准</div>
                @if ($tooling->next_calibration_at)
                    <div style="font-size:20px; font-weight:600; margin-top:4px; color:{{ $dueState === 'overdue' ? '#e03131' : ($dueState === 'warn' ? '#b36b00' : '#16233f') }}">
                        {{ $tooling->next_calibration_at->format('Y-m-d') }}
                    </div>
                    <div style="font-size:12px; color:#6b7a90; margin-top:4px">
                        周期 {{ $tooling->calibration_cycle_days ?? '—' }} 天 · 上次 {{ $tooling->last_calibrated_at?->format('Y-m-d') ?? '—' }}
                    </div>
                @else
                    <div style="font-size:16px; color:#8a97a8; margin-top:6px">未设校准周期</div>
                @endif
                <div style="font-size:13px; margin-top:6px; font-weight:600; color:{{ $dueState === 'overdue' ? '#e03131' : ($dueState === 'warn' ? '#b36b00' : '#227a39') }}">{{ $tooling->dueLabel() }}</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="mes-card" style="height:100%">
                <div style="font-size:12px; color:#8a97a8">保养</div>
                @if ($tooling->next_maintenance_at)
                    <div style="font-size:20px; font-weight:600; margin-top:4px; color:#16233f">{{ $tooling->next_maintenance_at->format('Y-m-d') }}</div>
                    <div style="font-size:12px; color:#6b7a90; margin-top:4px">
                        周期 {{ $tooling->maintenance_cycle_days ?? '—' }} 天 · 上次 {{ $tooling->last_maintained_at?->format('Y-m-d') ?? '—' }}
                    </div>
                @else
                    <div style="font-size:16px; color:#8a97a8; margin-top:6px">未设保养周期</div>
                @endif
            </div>
        </div>
    </div>

    @if ($canManage)
        <div class="mes-card" id="record" style="margin-bottom:14px">
            <div style="font-weight:600; margin-bottom:10px">登记履历</div>
            <form method="post" action="{{ route('mes.master.toolings.records.store', $tooling) }}">
                @csrf
                @if ($errors->any())
                    <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
                @endif
                <div class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label">类型</label>
                        <select name="type" class="form-select form-select-sm" id="recType" required>
                            @foreach (\App\Modules\Mes\Models\Tooling::RECORD_TYPES as $key => $label)
                                <option value="{{ $key }}" @selected(old('type', 'calibration') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">执行日期</label>
                        <input name="performed_at" type="date" class="form-control form-control-sm" value="{{ old('performed_at', date('Y-m-d')) }}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">结果</label>
                        <select name="result" class="form-select form-select-sm">
                            @foreach (\App\Modules\Mes\Models\Tooling::RESULTS as $key => $label)
                                <option value="{{ $key }}" @selected(old('result', 'pass') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">模次（仅使用）</label>
                        <input name="qty" type="number" min="0" class="form-control form-control-sm" value="{{ old('qty') }}" placeholder="1000">
                    </div>
                    <div class="col-md-2">
                        <button class="btn btn-sm btn-primary w-100">登记</button>
                    </div>
                    <div class="col-12">
                        <input name="note" class="form-control form-control-sm" value="{{ old('note') }}" maxlength="255" placeholder="备注：校准机构、维修内容、换件等">
                    </div>
                </div>
                <div style="margin-top:8px; font-size:12px; color:#8a97a8">
                    校准合格会自动重算下次校准日；校准不合格置「已到期」。使用登记按模次累加，达到寿命上限自动置「已到期」。
                </div>
            </form>
        </div>
    @endif

    <div class="mes-card">
        <div style="font-weight:600; margin-bottom:10px">履历（{{ $tooling->records->count() }} 条）</div>
        <table class="mes-table" style="font-size:12px">
            <thead>
            <tr>
                <th>日期</th>
                <th>类型</th>
                <th>结果</th>
                <th>模次</th>
                <th>下次到期</th>
                <th>执行人</th>
                <th>备注</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($tooling->records as $r)
                <tr>
                    <td>{{ $r->performed_at?->format('Y-m-d') }}</td>
                    <td>{{ $r->typeLabel() }}</td>
                    <td>
                        <span class="mes-badge {{ $r->result === 'fail' ? 'b-bad' : 'b-done' }}">{{ $r->resultLabel() }}</span>
                    </td>
                    <td>{{ $r->qty ?? '—' }}</td>
                    <td>{{ $r->next_due_at?->format('Y-m-d') ?? '—' }}</td>
                    <td>{{ $r->performer?->name ?? '—' }}</td>
                    <td>{{ $r->note ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center; color:#8a97a8; padding:20px">还没有履历记录</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if ($canManage)
        <div class="modal fade" id="editToolingModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <form method="post" action="{{ route('mes.master.toolings.update', $tooling) }}" class="modal-content">
                    @csrf
                    @method('PUT')
                    <div class="modal-header">
                        <h5 class="modal-title">修改台账信息</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">编码</label>
                                <input name="code" class="form-control form-control-sm" value="{{ $tooling->code }}" required maxlength="32">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">名称</label>
                                <input name="name" class="form-control form-control-sm" value="{{ $tooling->name }}" required maxlength="80">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">类别</label>
                                <select name="category" class="form-select form-select-sm" required>
                                    @foreach (\App\Modules\Mes\Models\Tooling::CATEGORIES as $key => $label)
                                        <option value="{{ $key }}" @selected($tooling->category === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label">规格 / 型号</label>
                                <input name="spec" class="form-control form-control-sm" value="{{ $tooling->spec }}" maxlength="120">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">状态</label>
                                <select name="status" class="form-select form-select-sm">
                                    @foreach (\App\Modules\Mes\Models\Tooling::STATUSES as $key => $label)
                                        <option value="{{ $key }}" @selected($tooling->status === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">工作中心</label>
                                <select name="work_center_id" class="form-select form-select-sm">
                                    <option value="">不指定</option>
                                    @foreach (\App\Modules\Mes\Models\WorkCenter::query()->orderBy('code')->get(['id','code','name']) as $wc)
                                        <option value="{{ $wc->id }}" @selected($tooling->work_center_id === $wc->id)>{{ $wc->code }} {{ $wc->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">存放位置</label>
                                <input name="location" class="form-control form-control-sm" value="{{ $tooling->location }}" maxlength="80">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">保管人</label>
                                <input name="keeper" class="form-control form-control-sm" value="{{ $tooling->keeper }}" maxlength="40">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">寿命上限</label>
                                <input name="life_limit" type="number" min="1" class="form-control form-control-sm" value="{{ $tooling->life_limit }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">寿命单位</label>
                                <select name="life_unit" class="form-select form-select-sm">
                                    <option value="shots" @selected($tooling->life_unit === 'shots')>模次</option>
                                    <option value="days" @selected($tooling->life_unit === 'days')>天</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">校准周期（天）</label>
                                <input name="calibration_cycle_days" type="number" min="1" max="3650" class="form-control form-control-sm" value="{{ $tooling->calibration_cycle_days }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">保养周期（天）</label>
                                <input name="maintenance_cycle_days" type="number" min="1" max="3650" class="form-control form-control-sm" value="{{ $tooling->maintenance_cycle_days }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">量具证书号</label>
                                <input name="certificate_no" class="form-control form-control-sm" value="{{ $tooling->certificate_no }}" maxlength="60">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">备注</label>
                                <input name="remark" class="form-control form-control-sm" value="{{ $tooling->remark }}" maxlength="255">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">取消</button>
                        <button class="btn btn-sm btn-primary">保存</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endsection
