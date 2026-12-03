@extends('mes::layouts.app')

@section('title', '人员资质与技能矩阵')
@section('sub', '技能目录 · 人员×技能矩阵 · 证书到期预警 · 工序持证上岗校验')

@php
    $me = auth('mes')->user();
    $canManage = $me && $me->hasPermissionTo('skill.manage', 'mes');
    $stateClass = ['valid' => 'b-done', 'soon' => 'b-wait', 'expired' => 'b-bad'];
    $stateText = ['valid' => '有效', 'soon' => '即将到期', 'expired' => '已过期'];
    $today = \Illuminate\Support\Carbon::today();
@endphp

@push('styles')
    <style>
        .skill-matrix { border-collapse: separate; border-spacing: 0; min-width: 760px; }
        .skill-matrix th, .skill-matrix td { border-bottom: 1px solid #edf1f7; padding: 7px 8px; font-size: 12px; vertical-align: middle; }
        .skill-matrix thead th { background: #f8fafc; position: sticky; top: 0; z-index: 2; white-space: nowrap; }
        .skill-matrix tbody th { background: #fff; position: sticky; left: 0; z-index: 1; text-align: left; min-width: 150px; }
        .skill-cell { display: block; width: 100%; border: 1px solid #e7edf5; background: #fff; border-radius: 8px; padding: 4px 6px; text-align: left; line-height: 1.35; }
        .skill-cell:hover { border-color: #1677b8; background: #f5fbff; }
        .skill-cell.has { border-color: transparent; }
        .skill-cell.valid { background: #eefaf3; }
        .skill-cell.soon { background: #fff8e8; }
        .skill-cell.expired { background: #fff0f0; }
        .skill-cell .lv { font-weight: 600; color: #16233f; }
        .skill-cell .dt { color: #6b7a90; font-size: 11px; }
        .skill-cell.empty { color: #9aa8bd; text-align: center; border-style: dashed; }
        .grp-title { font-weight: 600; color: #16233f; margin: 18px 0 8px; }
        .legend span { margin-right: 12px; font-size: 12px; color: #5b6b80; }
    </style>
@endpush

@section('content')
    <div class="mes-kpis">
        <div class="mes-kpi">
            <div class="lbl">技能项</div>
            <div class="num">{{ $skills->count() }}<small>项</small></div>
            <div class="hint">工序 / 质量 / 设备 / 安全</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">持证记录</div>
            <div class="num">{{ $stat['certs'] }}<small>张</small></div>
            <div class="hint">已覆盖 {{ $stat['covered'] }} / {{ $stat['people'] }} 人</div>
        </div>
        <div class="mes-kpi {{ $stat['soon'] > 0 ? 'orange' : 'ok' }}">
            <div class="lbl">30 天内到期</div>
            <div class="num">{{ $stat['soon'] }}</div>
            <div class="hint">提前安排复训 / 换证</div>
        </div>
        <div class="mes-kpi {{ $stat['expired'] > 0 ? 'bad' : 'ok' }}">
            <div class="lbl">已过期</div>
            <div class="num">{{ $stat['expired'] }}</div>
            <div class="hint">过期证书不能上岗</div>
        </div>
    </div>

    @if ($upcoming->isNotEmpty())
        <div class="mes-card">
            <div class="grp-title" style="margin-top:0">
                <i class="fa-solid fa-bell" style="color:#e8890c"></i> 证书到期预警
            </div>
            <table class="mes-table" style="font-size:12px">
                <thead>
                <tr><th>人员</th><th>班组 / 部门</th><th>技能</th><th>等级</th><th>证书号</th><th>到期日</th><th>状态</th></tr>
                </thead>
                <tbody>
                @foreach ($upcoming as $c)
                    <tr class="{{ $c->state() === 'expired' ? 'row-bad' : 'row-warn' }}">
                        <td>{{ $c->user?->name }}</td>
                        <td>{{ $c->user?->team ?? '—' }}</td>
                        <td>{{ $c->skill?->name }}</td>
                        <td>{{ $c->levelLabel() }}</td>
                        <td>{{ $c->certificate_no ?? '—' }}</td>
                        <td>{{ $c->expires_at?->format('Y-m-d') ?? '长期' }}</td>
                        <td><span class="mes-badge {{ $stateClass[$c->state()] ?? 'b-draft' }}">{{ $c->stateLabel() }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:10px">
            <div>
                <span class="grp-title" style="margin:0">人员 × 技能矩阵</span>
                <div class="legend" style="margin-top:6px">
                    <span><b style="color:#1d9d61">绿</b> 有效</span>
                    <span><b style="color:#c98100">黄</b> 30 天内到期</span>
                    <span><b style="color:#d33">红</b> 已过期</span>
                    <span>点格子登记 / 修改，`＋` 表示未持证</span>
                </div>
            </div>
        </div>

        <div style="overflow:auto; max-height:520px">
            <table class="skill-matrix" style="width:100%">
                <thead>
                <tr>
                    <th>人员</th>
                    @foreach ($skills as $s)
                        <th title="{{ $s->categoryLabel() }}">{{ $s->name }}<br><span style="font-weight:400;color:#8593a8">{{ $s->code }}</span></th>
                    @endforeach
                </tr>
                </thead>
                <tbody>
                @foreach ($users as $u)
                    <tr>
                        <th>
                            {{ $u->name }}<br>
                            <span style="font-weight:400; color:#8593a8; font-size:11px">
                                {{ $u->employee_no ?? '' }}{{ $u->team ? ' · ' . $u->team : '' }}{{ $u->position?->name ? ' · ' . $u->position->name : '' }}
                            </span>
                        </th>
                        @foreach ($skills as $s)
                            @php $cert = $matrix[$u->id][$s->id] ?? null; @endphp
                            @if ($cert)
                                <td>
                                    <button type="button"
                                            class="skill-cell has {{ $cert->state() }}"
                                            data-bs-toggle="modal" data-bs-target="#certModal"
                                            data-user-id="{{ $u->id }}" data-user-name="{{ $u->name }}"
                                            data-skill-id="{{ $s->id }}" data-skill-name="{{ $s->name }}"
                                            data-level="{{ $cert->level }}"
                                            data-certified="{{ $cert->certified_at?->format('Y-m-d') }}"
                                            data-expires="{{ $cert->expires_at?->format('Y-m-d') }}"
                                            data-certno="{{ $cert->certificate_no }}"
                                            data-cert-id="{{ $cert->id }}">
                                        <span class="lv">{{ $cert->levelLabel() }}</span>
                                        <span class="dt">{{ $cert->expires_at?->format('Y-m-d') ?? '长期' }}</span>
                                    </button>
                                </td>
                            @else
                                <td>
                                    <button type="button"
                                            class="skill-cell empty"
                                            data-bs-toggle="modal" data-bs-target="#certModal"
                                            data-user-id="{{ $u->id }}" data-user-name="{{ $u->name }}"
                                            data-skill-id="{{ $s->id }}" data-skill-name="{{ $s->name }}"
                                            data-level="1" data-certified="{{ $today->toDateString() }}"
                                            data-expires="" data-certno="" data-cert-id="">
                                        ＋
                                    </button>
                                </td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:10px">
            <span class="grp-title" style="margin:0">技能目录</span>
            @if ($canManage)
                <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#skillModal">+ 新增技能</button>
            @endif
        </div>
        <table class="mes-table" style="font-size:12px">
            <thead>
            <tr><th>编码</th><th>技能名称</th><th>类别</th><th>默认有效期</th><th>持证人数</th><th>状态</th><th>说明</th><th>操作</th></tr>
            </thead>
            <tbody>
            @foreach ($skills as $s)
                @php $holders = $matrix->filter(fn ($row) => $row->has($s->id))->count(); @endphp
                <tr>
                    <td><b>{{ $s->code }}</b></td>
                    <td>{{ $s->name }}</td>
                    <td>{{ $s->categoryLabel() }}</td>
                    <td>{{ $s->validity_days ? $s->validity_days . ' 天' : '长期' }}</td>
                    <td>{{ $holders }} 人</td>
                    <td><span class="mes-badge {{ $s->is_active ? 'b-done' : 'b-draft' }}">{{ $s->is_active ? '启用' : '停用' }}</span></td>
                    <td>{{ $s->remark ?? '—' }}</td>
                    <td>
                        @if ($canManage)
                            <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2"
                                    data-bs-toggle="modal" data-bs-target="#skillEditModal"
                                    data-id="{{ $s->id }}" data-code="{{ $s->code }}" data-name="{{ $s->name }}"
                                    data-category="{{ $s->category }}" data-validity="{{ $s->validity_days }}"
                                    data-active="{{ $s->is_active ? 1 : 0 }}" data-remark="{{ $s->remark }}">
                                编辑
                            </button>
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    @if ($canManage)
        <div class="modal fade" id="skillModal" tabindex="-1">
            <div class="modal-dialog">
                <form class="modal-content" method="post" action="{{ route('mes.master.skills.store') }}">
                    @csrf
                    <div class="modal-header"><h5 class="modal-title">新增技能</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                    <div class="modal-body">
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label">技能编码</label>
                                <input name="code" class="form-control" placeholder="SMT-PLACE" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label">技能名称</label>
                                <input name="name" class="form-control" placeholder="SMT 贴片操作" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label">类别</label>
                                <select name="category" class="form-select">
                                    @foreach (\App\Modules\Mes\Models\Skill::CATEGORIES as $key => $label)
                                        <option value="{{ $key }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label">默认有效期（天）</label>
                                <input name="validity_days" type="number" min="1" max="3650" class="form-control" placeholder="730，留空为长期">
                            </div>
                            <div class="col-12">
                                <label class="form-label">说明</label>
                                <input name="remark" class="form-control" maxlength="255" placeholder="适用范围、培训要求">
                            </div>
                            <div class="col-12">
                                <div class="form-check">
                                    <input type="checkbox" class="form-check-input" name="is_active" value="1" id="newSkillActive" checked>
                                    <label class="form-check-label" for="newSkillActive">启用</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer"><button class="btn btn-primary">保存</button></div>
                </form>
            </div>
        </div>

        <div class="modal fade" id="skillEditModal" tabindex="-1">
            <div class="modal-dialog">
                <form class="modal-content" method="post" id="skillEditForm">
                    @csrf
                    @method('PUT')
                    <div class="modal-header"><h5 class="modal-title">编辑技能</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                    <div class="modal-body">
                        <div class="row g-2">
                            <div class="col-6"><label class="form-label">技能编码</label><input name="code" id="seCode" class="form-control" required></div>
                            <div class="col-6"><label class="form-label">技能名称</label><input name="name" id="seName" class="form-control" required></div>
                            <div class="col-6">
                                <label class="form-label">类别</label>
                                <select name="category" id="seCategory" class="form-select">
                                    @foreach (\App\Modules\Mes\Models\Skill::CATEGORIES as $key => $label)
                                        <option value="{{ $key }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6"><label class="form-label">默认有效期（天）</label><input name="validity_days" id="seValidity" type="number" min="1" max="3650" class="form-control"></div>
                            <div class="col-12"><label class="form-label">说明</label><input name="remark" id="seRemark" class="form-control" maxlength="255"></div>
                            <div class="col-12">
                                <div class="form-check">
                                    <input type="checkbox" class="form-check-input" name="is_active" value="1" id="seActive">
                                    <label class="form-check-label" for="seActive">启用</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer"><button class="btn btn-primary">保存</button></div>
                </form>
            </div>
        </div>
    @endif

    <div class="modal fade" id="certModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="post" id="certForm" action="{{ route('mes.master.skills.certifications.store') }}">
                    @csrf
                    <input type="hidden" name="user_id" id="cUser">
                    <input type="hidden" name="skill_id" id="cSkill">
                    <div class="modal-header">
                        <h5 class="modal-title" id="certTitle">登记资质</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label">等级</label>
                                <select name="level" id="cLevel" class="form-select">
                                    @foreach ($levels as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label">证书号</label>
                                <input name="certificate_no" id="cNo" class="form-control" maxlength="60">
                            </div>
                            <div class="col-6">
                                <label class="form-label">发证日期</label>
                                <input name="certified_at" id="cCertified" type="date" class="form-control" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label">到期日</label>
                                <input name="expires_at" id="cExpires" type="date" class="form-control">
                                <div class="form-text">留空按技能默认有效期计算</div>
                            </div>
                        </div>
                        @if (! $canManage)
                            <div class="alert alert-warning mt-3 mb-0" style="font-size:12px">当前账号只能查看，授证需要「技能资质维护」权限。</div>
                        @endif
                    </div>
                    <div class="modal-footer">
                        @if ($canManage)
                            <button type="submit" class="btn btn-primary">保存</button>
                        @endif
                    </div>
                </form>
                @if ($canManage)
                    <form method="post" id="revokeForm" action="" style="padding:0 16px 14px">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-sm btn-outline-danger" onclick="return confirm('确定撤销这张证书？撤销后该员工不能再上岗此工序。')">撤销持证</button>
                    </form>
                @endif
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('[data-bs-target="#certModal"]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const d = btn.dataset;
                document.getElementById('certTitle').textContent = (d.certId ? '修改资质：' : '登记资质：') + d.userName + ' / ' + d.skillName;
                document.getElementById('cUser').value = d.userId;
                document.getElementById('cSkill').value = d.skillId;
                document.getElementById('cLevel').value = d.level || '1';
                document.getElementById('cCertified').value = d.certified || '';
                document.getElementById('cExpires').value = d.expires || '';
                document.getElementById('cNo').value = d.certno || '';
                const revoke = document.getElementById('revokeForm');
                if (revoke) {
                    revoke.style.display = d.certId ? '' : 'none';
                    revoke.action = d.certId ? '{{ url('/mes/master/skills/certifications') }}/' + d.certId : '';
                }
            });
        });

        document.querySelectorAll('[data-bs-target="#skillEditModal"]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const d = btn.dataset;
                document.getElementById('skillEditForm').action = '{{ url('/mes/master/skills') }}/' + d.id;
                document.getElementById('seCode').value = d.code;
                document.getElementById('seName').value = d.name;
                document.getElementById('seCategory').value = d.category;
                document.getElementById('seValidity').value = d.validity || '';
                document.getElementById('seRemark').value = d.remark || '';
                document.getElementById('seActive').checked = d.active === '1';
            });
        });
    </script>
@endpush
