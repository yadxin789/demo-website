@extends('mes::layouts.app')

@section('title', '排班表')
@section('sub', '产线 × 班次 × 日期的周排班 · 班组与计划人数')

@push('styles')
    <style>
        .shift-week { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .shift-nav { display: inline-flex; gap: 6px; }
        .shift-grid { min-width: 980px; }
        .shift-grid th:first-child, .shift-grid td:first-child { min-width: 190px; }
        .shift-grid th:not(:first-child), .shift-grid td:not(:first-child) { min-width: 112px; }
        .shift-chip { width: 100%; border: 1px solid #dbe5f0; background: #f7fbff; border-radius: 8px; padding: 6px 7px; text-align: left; line-height: 1.3; }
        .shift-chip:hover { border-color: #35c2f0; background: #effaff; }
        .shift-chip.confirmed { background: #effbf4; border-color: #b9e8cd; }
        .shift-chip.planned { background: #fff9ed; border-color: #f0d8a5; }
        .shift-chip b { display: block; color: #16233f; font-size: 12px; }
        .shift-chip small { color: #8593a8; font-size: 10px; }
        .shift-add { width: 100%; border: 1px dashed #c8d8e8; background: transparent; color: #8aa0b8; border-radius: 8px; padding: 7px 0; font-size: 12px; }
        .shift-add:hover { border-color: #35c2f0; color: #1677b8; background: #f6fcff; }
        .shift-link { display: inline-block; font-size: 10px; margin-top: 3px; color: #1677b8; text-decoration: none; }
        .shift-link.warn { color: #c98100; }
        .shift-link.bad { color: #d33; }
        .shift-line small { color: #8593a8; display: block; font-size: 10px; }
        .shift-now { font-size: 12px; color: #6b7a90; }
    </style>
@endpush

@section('content')
    @include('mes::partials.org-scope-banner')

    <div class="mes-kpis">
        <div class="mes-kpi">
            <div class="lbl">本周排班</div>
            <div class="num">{{ $stat['schedules'] }}<small>条</small></div>
            <div class="hint">覆盖 {{ $stat['lines'] }} 条产线 · 计划 {{ $stat['headcount'] }} 人</div>
        </div>
        <div class="mes-kpi ok">
            <div class="lbl">已确认</div>
            <div class="num">{{ $stat['confirmed'] }}</div>
            <div class="hint">本周已锁定的班次</div>
        </div>
        <div class="mes-kpi {{ $stat['pending'] > 0 ? 'orange' : 'ok' }}">
            <div class="lbl">待确认交接</div>
            <div class="num">{{ $stat['pending'] }}</div>
            <div class="hint">本周共 {{ $stat['handovers'] }} 张交接单</div>
        </div>
        <div class="mes-kpi {{ $stat['critical_items'] > 0 ? 'bad' : 'ok' }}">
            <div class="lbl">未闭环事项</div>
            <div class="num">{{ $stat['open_items'] }}</div>
            <div class="hint">其中严重 {{ $stat['critical_items'] }} 项</div>
        </div>
    </div>

    <div class="mes-card">
        <div class="shift-week" style="justify-content:space-between">
            <div class="shift-week">
                <div class="shift-nav">
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.shifts.schedule.index', ['date' => $weekStart->copy()->subDay()->toDateString()]) }}">‹ 上一周</a>
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.shifts.schedule.index', ['date' => $weekEnd->copy()->addDay()->toDateString()]) }}">下一周 ›</a>
                </div>
                <div style="font-weight:600">{{ $weekStart->format('Y-m-d') }} ～ {{ $weekEnd->format('Y-m-d') }}</div>
                <div class="shift-now">当前：{{ $currentShift?->name ?? '非排班时间' }}</div>
            </div>
            <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap">
                <form method="get" style="display:flex; gap:6px">
                    <input type="date" name="date" value="{{ $weekStart->toDateString() }}" class="form-control form-control-sm" style="width:150px">
                    <button class="btn btn-sm btn-outline-secondary">跳到</button>
                </form>
                @if ($canManage)
                    <button class="btn btn-sm btn-primary" onclick="newSchedule(null, null, '{{ $weekStart->toDateString() }}')">+ 新增排班</button>
                @endif
            </div>
        </div>

        <div style="overflow:auto; margin-top:12px">
            <table class="mes-table shift-grid" style="font-size:12px">
                <thead>
                <tr>
                    <th>产线 / 班次</th>
                    @foreach ($dates as $i => $date)
                        <th style="text-align:center">
                            {{ $date->format('m-d') }}
                            <div style="font-size:10px; color:#8593a8; font-weight:400">周{{ ['一','二','三','四','五','六','日'][$i] }}</div>
                        </th>
                    @endforeach
                </tr>
                </thead>
                <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td class="shift-line">
                            <b>{{ $row['line']->name }}</b>
                            <small>{{ $row['line']->code }} · {{ $row['line']->workshop?->name }}</small>
                            <div style="margin-top:4px">
                                <span class="mes-badge b-draft">{{ $row['shift']->name }}</span>
                                <span style="color:#8593a8; font-size:10px">{{ $row['shift']->start_time }}–{{ $row['shift']->end_time }}</span>
                            </div>
                        </td>
                        @foreach ($dates as $i => $date)
                            @php $cell = $row['cells'][$i] @endphp
                            <td>
                                @if ($cell)
                                    <button type="button" class="shift-chip {{ $cell->status }}"
                                            onclick="editSchedule({{ Js::from([
                                                'id' => $cell->id,
                                                'schedule_date' => $cell->schedule_date->toDateString(),
                                                'production_line_id' => $cell->production_line_id,
                                                'shift_id' => $cell->shift_id,
                                                'team_name' => $cell->team_name,
                                                'leader_id' => $cell->leader_id,
                                                'planned_headcount' => $cell->planned_headcount,
                                                'status' => $cell->status,
                                                'note' => $cell->note,
                                            ]) }})">
                                        <b>{{ $cell->team_name ?: '未填班组' }}</b>
                                        <small>{{ $cell->status === 'confirmed' ? '已确认' : '待确认' }} · {{ $cell->leader?->name ?? '未指定' }}</small>
                                    </button>
                                    @if ($cell->handover)
                                        <a class="shift-link {{ $cell->handover->critical_items > 0 ? 'bad' : ($cell->handover->open_items > 0 ? 'warn' : '') }}"
                                           href="{{ route('mes.shifts.handovers.show', $cell->handover) }}">
                                            交接 {{ $cell->handover->open_items }} 项未闭环
                                        </a>
                                    @elseif ($canManage)
                                        <a class="shift-link" href="{{ route('mes.shifts.handovers.create', ['schedule' => $cell->id]) }}">发起交接</a>
                                    @endif
                                @else
                                    @if ($canManage)
                                        <button type="button" class="shift-add"
                                                onclick="newSchedule({{ $row['line']->id }}, {{ $row['shift']->id }}, '{{ $date->toDateString() }}')">＋</button>
                                    @else
                                        <span style="color:#b8c5d4; font-size:11px">—</span>
                                    @endif
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div style="font-size:12px; color:#8593a8; margin-top:8px">
            排班按「产线 + 日期 + 班次」唯一。点击已排班次可编辑；点「发起交接」进入接班交接单。
        </div>
    </div>

    @if ($canManage)
        <div class="modal fade" id="scheduleModal" tabindex="-1">
            <div class="modal-dialog">
                <form class="modal-content" method="post" id="scheduleForm" action="{{ route('mes.shifts.schedule.store') }}">
                    @csrf
                    <input type="hidden" name="_method" value="POST" id="scheduleMethod">
                    <div class="modal-header">
                        <h5 class="modal-title" id="scheduleTitle">新增排班</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        @if ($errors->any())
                            <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
                        @endif
                        <div class="row g-3">
                            <div class="col-6">
                                <label class="form-label">日期</label>
                                <input type="date" name="schedule_date" id="scheduleDate" class="form-control" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label">班次</label>
                                <select name="shift_id" id="scheduleShift" class="form-select" required>
                                    @foreach ($shifts as $shift)
                                        <option value="{{ $shift->id }}">{{ $shift->name }}（{{ $shift->start_time }}–{{ $shift->end_time }}）</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">产线</label>
                                <select name="production_line_id" id="scheduleLine" class="form-select" required>
                                    @foreach ($lines as $line)
                                        <option value="{{ $line->id }}">{{ $line->code }} · {{ $line->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label">班组</label>
                                <input name="team_name" id="scheduleTeam" class="form-control" placeholder="如 SMT 甲班">
                            </div>
                            <div class="col-6">
                                <label class="form-label">负责人</label>
                                <select name="leader_id" id="scheduleLeader" class="form-select">
                                    <option value="">未指定</option>
                                    @foreach ($users as $user)
                                        <option value="{{ $user->id }}">{{ $user->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label">计划人数</label>
                                <input type="number" name="planned_headcount" id="scheduleHeadcount" class="form-control" min="0" max="999" value="0">
                            </div>
                            <div class="col-6">
                                <label class="form-label">状态</label>
                                <select name="status" id="scheduleStatus" class="form-select">
                                    <option value="planned">待确认</option>
                                    <option value="confirmed">已确认</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">备注</label>
                                <textarea name="note" id="scheduleNote" class="form-control" rows="2" maxlength="500"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">取消</button>
                        <button class="btn btn-primary">保存</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
<script>
const scheduleModal = document.getElementById('scheduleModal');
const scheduleForm = document.getElementById('scheduleForm');
const scheduleMethod = document.getElementById('scheduleMethod');
const scheduleTitle = document.getElementById('scheduleTitle');

function setScheduleFields(data) {
    document.getElementById('scheduleDate').value = data.schedule_date || '';
    document.getElementById('scheduleLine').value = data.production_line_id || '';
    document.getElementById('scheduleShift').value = data.shift_id || '';
    document.getElementById('scheduleTeam').value = data.team_name || '';
    document.getElementById('scheduleLeader').value = data.leader_id || '';
    document.getElementById('scheduleHeadcount').value = data.planned_headcount || 0;
    document.getElementById('scheduleStatus').value = data.status || 'planned';
    document.getElementById('scheduleNote').value = data.note || '';
}

function newSchedule(lineId, shiftId, date) {
    scheduleForm.action = "{{ route('mes.shifts.schedule.store') }}";
    scheduleMethod.value = 'POST';
    scheduleTitle.textContent = '新增排班';
    setScheduleFields({schedule_date: date, production_line_id: lineId, shift_id: shiftId, status: 'planned'});
    if (scheduleModal) {
        new bootstrap.Modal(scheduleModal).show();
    }
}

function editSchedule(data) {
    scheduleForm.action = "/mes/shifts/schedule/" + data.id;
    scheduleMethod.value = 'PUT';
    scheduleTitle.textContent = '编辑排班 · ' + data.schedule_date;
    setScheduleFields(data);
    if (scheduleModal) {
        new bootstrap.Modal(scheduleModal).show();
    }
}
</script>
@endpush
