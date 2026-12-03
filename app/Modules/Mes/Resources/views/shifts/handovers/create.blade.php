@extends('mes::layouts.app')

@section('title', '发起交接班')
@section('sub', '接班前清点上一班遗留事项')

@push('styles')
    <style>
        .ho-context { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
        .ho-context .box { background: #f7fbff; border: 1px solid #e2ecf5; border-radius: 10px; padding: 10px 12px; }
        .ho-context .lbl { color: #8593a8; font-size: 11px; }
        .ho-context .val { font-size: 15px; font-weight: 600; color: #16233f; margin-top: 2px; }
        .item-row td { vertical-align: top; }
        .item-row input, .item-row select, .item-row textarea { font-size: 12px; }
    </style>
@endpush

@section('content')
    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap">
            <div>
                <div style="font-size:18px; font-weight:700">{{ $schedule->schedule_date->format('Y-m-d') }} · {{ $schedule->shift?->name }}</div>
                <div style="color:#6b7a90; margin-top:4px">
                    {{ $schedule->line?->code }} · {{ $schedule->line?->name }}
                    <span style="color:#b8c5d4">|</span>
                    班组：{{ $schedule->team_name ?: '未填' }}
                    <span style="color:#b8c5d4">|</span>
                    负责人：{{ $schedule->leader?->name ?? '未指定' }}
                </div>
            </div>
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.shifts.schedule.index', ['date' => $schedule->schedule_date->toDateString()]) }}">返回排班表</a>
        </div>

        <div class="ho-context" style="margin-top:14px">
            <div class="box">
                <div class="lbl">上一班</div>
                <div class="val">{{ $outgoing?->shift?->name ?? '无排班' }}</div>
                <div style="font-size:11px; color:#8593a8">{{ $outgoing?->schedule_date?->format('m-d') ?? '—' }}</div>
            </div>
            <div class="box">
                <div class="lbl">本线在制工单</div>
                <div class="val">{{ $snapshot['orders'] }}<small style="font-size:11px; color:#8593a8"> 张</small></div>
            </div>
            <div class="box">
                <div class="lbl">本线设备</div>
                <div class="val">{{ $snapshot['equipments'] }}<small style="font-size:11px; color:#8593a8"> 台</small></div>
            </div>
            <div class="box">
                <div class="lbl">本线待检</div>
                <div class="val">{{ $snapshot['inspections'] }}<small style="font-size:11px; color:#8593a8"> 单</small></div>
            </div>
        </div>
    </div>

    <form method="post" action="{{ route('mes.shifts.handovers.store') }}">
        @csrf
        <input type="hidden" name="schedule_id" value="{{ $schedule->id }}">

        <div class="mes-card">
            <div style="font-weight:600; margin-bottom:10px">交接内容</div>
            @if ($errors->any())
                <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
            @endif
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label">交接摘要</label>
                    <textarea name="summary" class="form-control" rows="3" maxlength="2000">{{ old('summary', $suggestedSummary) }}</textarea>
                    <div style="font-size:11px; color:#8593a8; margin-top:3px">系统按上一班、在制工单、设备和待检单生成建议，可按现场实际情况改写。</div>
                </div>
                <div class="col-6">
                    <label class="form-label">遗留问题</label>
                    <textarea name="issues" class="form-control" rows="3" maxlength="2000" placeholder="未完成的工单、待处理异常、待确认物料等">{{ old('issues') }}</textarea>
                </div>
                <div class="col-6">
                    <label class="form-label">安全提示</label>
                    <textarea name="safety_note" class="form-control" rows="3" maxlength="1000" placeholder="设备挂牌、危险源、防护用品等">{{ old('safety_note') }}</textarea>
                </div>
            </div>
        </div>

        <div class="mes-card">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:10px">
                <div style="font-weight:600">交接事项 <span style="color:#8593a8; font-weight:400; font-size:12px">（可留空，接班后继续补录）</span></div>
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="addItem()">+ 添加事项</button>
            </div>
            <div style="overflow:auto">
                <table class="mes-table" style="font-size:12px; min-width:900px">
                    <thead>
                    <tr>
                        <th style="width:125px">类别</th>
                        <th style="width:220px">事项</th>
                        <th>说明</th>
                        <th style="width:110px">严重程度</th>
                        <th style="width:130px">责任人</th>
                    </tr>
                    </thead>
                    <tbody id="itemRows">
                    @php
                        $oldItems = old('items', [
                            ['category' => 'production', 'title' => '', 'detail' => '', 'severity' => 'normal', 'owner' => ''],
                            ['category' => 'quality', 'title' => '', 'detail' => '', 'severity' => 'normal', 'owner' => ''],
                        ]);
                    @endphp
                    @foreach ($oldItems as $i => $item)
                        <tr class="item-row">
                            <td>
                                <select name="items[{{ $i }}][category]" class="form-select form-select-sm">
                                    @foreach ($categories as $key => $label)
                                        <option value="{{ $key }}" @selected(($item['category'] ?? '') === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td><input name="items[{{ $i }}][title]" class="form-control form-control-sm" value="{{ $item['title'] ?? '' }}" maxlength="128" placeholder="一句话事项"></td>
                            <td><input name="items[{{ $i }}][detail]" class="form-control form-control-sm" value="{{ $item['detail'] ?? '' }}" maxlength="500" placeholder="位置、数量、影响"></td>
                            <td>
                                <select name="items[{{ $i }}][severity]" class="form-select form-select-sm">
                                    @foreach ($severities as $key => $label)
                                        <option value="{{ $key }}" @selected(($item['severity'] ?? 'normal') === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td><input name="items[{{ $i }}][owner]" class="form-control form-control-sm" value="{{ $item['owner'] ?? '' }}" maxlength="64" placeholder="责任人"></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div style="display:flex; justify-content:flex-end; gap:8px; margin-bottom:20px">
            <a class="btn btn-outline-secondary" href="{{ route('mes.shifts.schedule.index', ['date' => $schedule->schedule_date->toDateString()]) }}">取消</a>
            <button class="btn btn-primary">创建交接单</button>
        </div>
    </form>
@endsection

@push('scripts')
<script>
let itemIndex = {{ count($oldItems) }};
const categoryOptions = `@foreach ($categories as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach`;
const severityOptions = `@foreach ($severities as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach`;

function addItem() {
    const tr = document.createElement('tr');
    tr.className = 'item-row';
    tr.innerHTML = '<td><select name="items[' + itemIndex + '][category]" class="form-select form-select-sm">' + categoryOptions + '</select></td>'
        + '<td><input name="items[' + itemIndex + '][title]" class="form-control form-control-sm" maxlength="128" placeholder="一句话事项"></td>'
        + '<td><input name="items[' + itemIndex + '][detail]" class="form-control form-control-sm" maxlength="500" placeholder="位置、数量、影响"></td>'
        + '<td><select name="items[' + itemIndex + '][severity]" class="form-select form-select-sm">' + severityOptions + '</select></td>'
        + '<td><input name="items[' + itemIndex + '][owner]" class="form-control form-control-sm" maxlength="64" placeholder="责任人"></td>';
    document.getElementById('itemRows').appendChild(tr);
    itemIndex++;
}
</script>
@endpush
