@extends('mes::layouts.app')

@section('title', '工装量具')
@section('sub', '夹具 · 模具 · 量具台账｜寿命预警、校准与保养到期提醒')

@php
    $me = auth('mes')->user();
    $canManage = $me && $me->hasPermissionTo('tooling.manage', 'mes');
    $statusClass = ['active' => 'b-done', 'expired' => 'b-bad', 'scrapped' => 'b-draft'];
@endphp

@push('styles')
    <style>
        .life-track { height: 8px; background: #eef2f8; border-radius: 6px; overflow: hidden; width: 120px; }
        .life-fill { height: 100%; background: linear-gradient(90deg, #35c2f0, #1677b8); }
        .life-fill.warn { background: linear-gradient(90deg, #ffb340, #ff8a2b); }
        .life-fill.bad { background: linear-gradient(90deg, #ff7a7a, #e03131); }
        .tabs { display: flex; gap: 6px; flex-wrap: wrap; }
        .tabs a { font-size: 13px; padding: 5px 12px; border-radius: 999px; border: 1px solid #e2e8f0; color: #4a5568; text-decoration: none; }
        .tabs a.on { background: #16233f; color: #fff; border-color: #16233f; }
        tr.row-warn td { background: #fffaf2; }
    </style>
@endpush

@section('content')
    <div class="mes-kpis">
        <div class="mes-kpi">
            <div class="lbl">台账总数</div>
            <div class="num">{{ $stat['total'] }}<small>项</small></div>
            <div class="hint">夹具 {{ $stat['fixture'] }} · 模具 {{ $stat['mold'] }} · 量具 {{ $stat['gauge'] }}</div>
        </div>
        <div class="mes-kpi {{ $stat['life_warn'] > 0 ? 'orange' : 'ok' }}">
            <div class="lbl">寿命预警</div>
            <div class="num">{{ $stat['life_warn'] }}</div>
            <div class="hint">已用 ≥ {{ \App\Modules\Mes\Models\Tooling::LIFE_WARN_PERCENT }}% 寿命</div>
        </div>
        <div class="mes-kpi {{ $stat['overdue'] > 0 ? 'bad' : ($stat['due_warn'] > 0 ? 'orange' : 'ok') }}">
            <div class="lbl">校准/保养到期</div>
            <div class="num">{{ $stat['due_warn'] }}</div>
            <div class="hint">{{ \App\Modules\Mes\Models\Tooling::DUE_WARN_DAYS }} 天内到期 · 已超期 {{ $stat['overdue'] }}</div>
        </div>
        <div class="mes-kpi {{ $stat['expired'] > 0 ? 'bad' : 'ok' }}">
            <div class="lbl">已到期 / 报废</div>
            <div class="num">{{ $stat['expired'] }}</div>
            <div class="hint">到期后应停用、维修或更换</div>
        </div>
    </div>

    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:14px">
            <div class="tabs">
                <a class="{{ $category === '' ? 'on' : '' }}" href="{{ route('mes.master.toolings.index', array_filter(['q' => $q, 'warn' => $warnOnly ? 1 : null])) }}">全部</a>
                @foreach (\App\Modules\Mes\Models\Tooling::CATEGORIES as $key => $label)
                    <a class="{{ $category === $key ? 'on' : '' }}"
                       href="{{ route('mes.master.toolings.index', array_filter(['category' => $key, 'q' => $q, 'warn' => $warnOnly ? 1 : null])) }}">{{ $label }}</a>
                @endforeach
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center">
                <form method="get" style="display:flex; gap:8px; align-items:center">
                    @if ($category !== '')<input type="hidden" name="category" value="{{ $category }}">@endif
                    <input name="q" value="{{ $q }}" class="form-control form-control-sm" style="width:190px" placeholder="编码 / 名称">
                    <label style="font-size:12px; color:#6b7a90; display:flex; align-items:center; gap:4px">
                        <input type="checkbox" name="warn" value="1" @checked($warnOnly)> 只看预警
                    </label>
                    <button class="btn btn-sm btn-outline-secondary">筛选</button>
                </form>
                @if ($canManage)
                    <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#toolingModal">+ 建账</button>
                @endif
            </div>
        </div>

        <table class="mes-table" style="font-size:12px">
            <thead>
            <tr>
                <th>编码</th>
                <th>名称 / 规格</th>
                <th>类别</th>
                <th>工作中心 / 位置</th>
                <th>寿命</th>
                <th>下次校准 / 保养</th>
                <th>状态</th>
                <th>操作</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($items as $t)
                @php
                    $pct = $t->lifePercent();
                    $state = $t->dueState();
                    $rowWarn = $t->isLifeWarning() || in_array($state, ['warn', 'overdue'], true);
                @endphp
                <tr class="{{ $rowWarn ? 'row-warn' : '' }}">
                    <td><a href="{{ route('mes.master.toolings.show', $t) }}" style="font-family:ui-monospace,Consolas,monospace">{{ $t->code }}</a></td>
                    <td>
                        {{ $t->name }}
                        @if ($t->spec)<div style="color:#8a97a8">{{ $t->spec }}</div>@endif
                    </td>
                    <td><span class="mes-badge {{ $t->category === 'gauge' ? 'b-released' : 'b-progress' }}">{{ $t->categoryLabel() }}</span></td>
                    <td>
                        {{ $t->workCenter?->code ?? '—' }}
                        @if ($t->location)<div style="color:#8a97a8">{{ $t->location }}</div>@endif
                    </td>
                    <td>
                        @if ($pct === null)
                            <span style="color:#8a97a8">—</span>
                        @else
                            <div style="display:flex; align-items:center; gap:8px">
                                <div class="life-track">
                                    <div class="life-fill {{ $pct >= 100 ? 'bad' : ($pct >= \App\Modules\Mes\Models\Tooling::LIFE_WARN_PERCENT ? 'warn' : '') }}"
                                         style="width:{{ min(100, $pct) }}%"></div>
                                </div>
                                <span style="font-variant-numeric:tabular-nums">{{ $t->life_used }}/{{ $t->life_limit }}</span>
                                <span style="color:{{ $pct >= 100 ? '#e03131' : ($pct >= 80 ? '#b36b00' : '#8a97a8') }}">{{ $pct }}%</span>
                            </div>
                        @endif
                        @if ($t->category === 'gauge' && $t->calibration_cycle_days)
                            <div style="color:#8a97a8">校准周期 {{ $t->calibration_cycle_days }} 天</div>
                        @endif
                    </td>
                    <td>
                        @if ($t->nextDueAt())
                            <div>{{ $t->nextDueAt()->format('Y-m-d') }}</div>
                            <div style="color:{{ $state === 'overdue' ? '#e03131' : ($state === 'warn' ? '#b36b00' : '#8a97a8') }}; font-weight:{{ in_array($state, ['overdue','warn'], true) ? 600 : 400 }}">
                                {{ $t->dueLabel() }}
                            </div>
                        @else
                            <span style="color:#8a97a8">未设周期</span>
                        @endif
                    </td>
                    <td><span class="mes-badge {{ $statusClass[$t->status] ?? 'b-draft' }}">{{ $t->statusLabel() }}</span></td>
                    <td>
                        <a class="btn btn-sm btn-outline-secondary" style="padding:1px 8px; font-size:12px"
                           href="{{ route('mes.master.toolings.show', $t) }}">详情</a>
                        @if ($canManage)
                            <a class="btn btn-sm btn-outline-primary" style="padding:1px 8px; font-size:12px"
                               href="{{ route('mes.master.toolings.show', $t) }}#record">登记</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center; color:#8a97a8; padding:22px">没有符合条件的工装量具</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if ($canManage)
        <div class="modal fade" id="toolingModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <form method="post" action="{{ route('mes.master.toolings.store') }}" class="modal-content">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">新建工装 / 量具台账</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        @if ($errors->any())
                            <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
                        @endif
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">编码</label>
                                <input name="code" class="form-control form-control-sm" value="{{ old('code') }}" placeholder="TL-MOLD-01" required maxlength="32">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">名称</label>
                                <input name="name" class="form-control form-control-sm" value="{{ old('name') }}" placeholder="上盖注塑模" required maxlength="80">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">类别</label>
                                <select name="category" class="form-select form-select-sm" required>
                                    @foreach (\App\Modules\Mes\Models\Tooling::CATEGORIES as $key => $label)
                                        <option value="{{ $key }}" @selected(old('category', 'fixture') === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label">规格 / 型号</label>
                                <input name="spec" class="form-control form-control-sm" value="{{ old('spec') }}" maxlength="120" placeholder="例如 0.02mm 数显卡尺 0-150">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">工作中心</label>
                                <select name="work_center_id" class="form-select form-select-sm">
                                    <option value="">不指定</option>
                                    @foreach ($centers as $wc)
                                        <option value="{{ $wc->id }}" @selected((int) old('work_center_id') === $wc->id)>{{ $wc->code }} {{ $wc->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">存放位置</label>
                                <input name="location" class="form-control form-control-sm" value="{{ old('location') }}" maxlength="80" placeholder="工具室 A-3">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">保管人</label>
                                <input name="keeper" class="form-control form-control-sm" value="{{ old('keeper') }}" maxlength="40">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">量具证书号</label>
                                <input name="certificate_no" class="form-control form-control-sm" value="{{ old('certificate_no') }}" maxlength="60">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">寿命上限</label>
                                <input name="life_limit" type="number" min="1" class="form-control form-control-sm" value="{{ old('life_limit') }}" placeholder="100000">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">已用</label>
                                <input name="life_used" type="number" min="0" class="form-control form-control-sm" value="{{ old('life_used', 0) }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">寿命单位</label>
                                <select name="life_unit" class="form-select form-select-sm">
                                    <option value="shots" @selected(old('life_unit', 'shots') === 'shots')>模次</option>
                                    <option value="days" @selected(old('life_unit') === 'days')>天</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">校准周期（天）</label>
                                <input name="calibration_cycle_days" type="number" min="1" max="3650" class="form-control form-control-sm" value="{{ old('calibration_cycle_days') }}" placeholder="365">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">保养周期（天）</label>
                                <input name="maintenance_cycle_days" type="number" min="1" max="3650" class="form-control form-control-sm" value="{{ old('maintenance_cycle_days') }}" placeholder="90">
                            </div>
                            <div class="col-md-9">
                                <label class="form-label">备注</label>
                                <input name="remark" class="form-control form-control-sm" value="{{ old('remark') }}" maxlength="255">
                            </div>
                        </div>
                        <div style="margin-top:10px; font-size:12px; color:#8a97a8">
                            量具填校准周期即从今天起算下次校准；模具/夹具填寿命上限，登记使用模次会自动累加并在达到上限时置「已到期」。
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">取消</button>
                        <button class="btn btn-sm btn-primary">建账</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
    <script>
        (function () {
            @if ($errors->any() && $canManage)
                var m = document.getElementById('toolingModal');
                if (m && window.bootstrap) new bootstrap.Modal(m).show();
            @endif
        })();
    </script>
@endpush
