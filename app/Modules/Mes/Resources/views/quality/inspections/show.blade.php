@extends('mes::layouts.app')

@section('title', '检验单 ' . $inspection->inspection_no)
@section('sub', '逐项录入实测值，超差项自动判不合格')

@section('content')
    @php
        $verdicts = $inspection->results->keyBy('item_name');
        $done = $inspection->result !== null;
    @endphp

    <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:14px">
        <div style="font-size:13px; color:#6b7a90">
            工单
            <a href="{{ route('mes.work-orders.show', $inspection->work_order_id) }}" style="color:#16233f; font-weight:600">{{ $inspection->workOrder?->order_no }}</a>
            · {{ $inspection->workOrder?->product?->name }}
            @if ($inspection->operation)
                · 工序 {{ $inspection->operation->op_no }} {{ $inspection->operation->op_name }}
            @endif
            @if ($inspection->lot_no)
                · 批次 <span style="font-family:ui-monospace,Consolas,monospace">{{ $inspection->lot_no }}</span>
            @endif
            · 模板 <span style="font-family:ui-monospace,Consolas,monospace">{{ $inspection->template?->code }}</span>
        </div>
        <div style="display:flex; gap:8px; align-items:center">
            @if ($inspection->result === 'pass')
                <span class="mes-badge b-done" style="font-size:14px; padding:6px 12px">判定合格</span>
            @elseif ($inspection->result === 'fail')
                <span class="mes-badge b-bad" style="font-size:14px; padding:6px 12px">判定不合格</span>
            @else
                <span class="mes-badge b-released" style="font-size:14px; padding:6px 12px">待检</span>
            @endif
            @if ($inspection->type === 'OQC')
                @php
                    $releaseBadge = match ($inspection->release_status) {
                        'released' => ['已放行', 'b-done'],
                        'submitted' => ['待 QE 复核', 'b-progress'],
                        'blocked' => ['不合格·禁止放行', 'b-bad'],
                        default => ['未提交', 'b-released'],
                    };
                @endphp
                <span class="mes-badge {{ $releaseBadge[1] }}" style="font-size:14px; padding:6px 12px">{{ $releaseBadge[0] }}</span>
            @endif
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.quality.inspections.index') }}">返回列表</a>
        </div>
    </div>

    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px">
            <div style="font-weight:600">检验项 · {{ count($items) }} 项</div>
            <div style="font-size:12px; color:#8a97a8">
                @if ($done)
                    上次由 {{ $inspection->inspector?->name ?? '—' }} 于 {{ $inspection->inspected_at?->format('Y-m-d H:i') }} 判定，可重检
                @else
                    实测值留空即判不合格
                @endif
            </div>
        </div>

        <form method="post" action="{{ route('mes.quality.inspections.submit', $inspection) }}">
            @csrf

            @if ($sampling)
                <div style="margin-bottom:14px; padding:12px 14px; border:1px solid #dbe7f5; border-radius:10px; background:#f8fbff">
                    <div style="display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap; align-items:center">
                        <div>
                            <span class="mes-badge b-progress">AQL {{ number_format((float) $sampling['aql'], 2) }}</span>
                            <span style="font-size:12px; color:#6b7a90; margin-left:6px">整批 {{ number_format((float) $sampling['lot_qty']) }} 件</span>
                        </div>
                        @if ($sampling['plan'])
                            <div style="font-size:13px; color:#4a5568">
                                样本量 <b>{{ $sampling['sample_size'] }}</b> 件 · 接收 <b>Ac {{ $sampling['accept_no'] }}</b> / 拒收 <b>Re {{ $sampling['reject_no'] }}</b>
                                <span style="font-size:12px; color:#8a97a8">（{{ $sampling['plan']->code }}）</span>
                            </div>
                        @endif
                    </div>

                    @if ($sampling['plan'])
                        <div style="display:flex; gap:16px; align-items:end; flex-wrap:wrap; margin-top:10px">
                            <div>
                                <label class="form-label" style="font-size:12px; margin-bottom:2px">抽检 {{ $sampling['sample_size'] }} 件中发现的不良数</label>
                                <input name="sample_defects" type="number" min="0" max="{{ $sampling['sample_size'] }}" class="form-control form-control-sm" style="width:150px"
                                       value="{{ old('sample_defects', $inspection->sample_defects ?? 0) }}" required>
                            </div>
                            <div style="font-size:12px; color:#6b7a90; padding-bottom:6px">
                                不良数 ≤ {{ $sampling['accept_no'] }} 接收整批；≥ {{ $sampling['reject_no'] }} 拒收整批。
                            </div>
                        </div>
                    @else
                        <div style="margin-top:8px; font-size:12px; color:#c92a2a">
                            当前批量 {{ $sampling['lot_qty'] }} 件在 AQL {{ number_format((float) $sampling['aql'], 2) }} 下没有匹配方案，请先到
                            <a href="{{ route('mes.quality.sampling.index') }}" style="color:#16233f; font-weight:600">AQL 抽样方案</a> 补维护批量段。
                        </div>
                    @endif
                </div>
            @endif

            <table class="mes-table" style="font-size:13px">
                <thead>
                <tr>
                    <th style="width:24%">检验项</th>
                    <th style="width:22%">标准 / 范围</th>
                    <th style="width:22%">实测值</th>
                    <th style="width:32%">判定</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($items as $idx => $item)
                    @php
                        $name = (string) ($item['name'] ?? ('项目 ' . ($idx + 1)));
                        $prev = $verdicts->get($name);
                        $val = $prev ? (string) $prev->actual_value : (string) ($previous[$name] ?? ($item['expect'] ?? ''));
                    @endphp
                    <tr>
                        <td>{{ $name }}</td>
                        <td style="font-family:ui-monospace,Consolas,monospace; color:#4a5568">
                            {{ $service->stdText($item) }}
                            @if (! empty($item['unit']))<span style="color:#8a97a8">{{ $item['unit'] }}</span>@endif
                            @if (! empty($item['expect']))
                                <div style="font-size:11px; color:#8a97a8">合格样本 {{ $item['expect'] }}</div>
                            @endif
                        </td>
                        <td>
                            <input name="actual[{{ $idx }}]" class="form-control form-control-sm" value="{{ $val }}" placeholder="实测值">
                        </td>
                        <td>
                            @if ($prev)
                                <span class="mes-badge {{ $prev->verdict === 'ok' ? 'b-done' : 'b-bad' }}">{{ $prev->verdict === 'ok' ? '合格' : '超差' }}</span>
                            @else
                                <span style="color:#a8b3c1">未判定</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            <div style="display:flex; justify-content:space-between; align-items:center; margin-top:14px">
                <div style="font-size:12px; color:#8a97a8">
                    提交后按规则自动出整体结论；判不合格就去不良记录页登记处置方式。
                </div>
                <button class="btn btn-primary">{{ $done ? '重新检验并覆盖结果' : '提交检验结果' }}</button>
            </div>
        </form>
    </div>

    @if ($inspection->type === 'OQC' && $inspection->result === 'pass' && $inspection->release_status !== 'released')
        @php
            $me = auth('mes')->user();
            $canRelease = $me?->can('quality.oqc.release') ?? false;
            $isSubmitter = (int) $inspection->submitted_by === (int) $me?->id;
        @endphp
        <div class="mes-card" style="margin-top:14px; border-left:4px solid #1c7ed6">
            <div style="font-weight:600; margin-bottom:6px">OQC 复核放行</div>
            <div style="font-size:13px; color:#4a5568; margin-bottom:10px">
                检验员已提交合格结论；需由 QE 复核放行后，仓库才能完工入库。
                @if ($inspection->submitted_by)
                    <span style="color:#8a97a8">提交人：{{ $inspection->submitted_by === $inspection->inspector_id ? ($inspection->inspector?->name ?? '—') : '—' }}</span>
                @endif
            </div>
            @if ($canRelease && ! $isSubmitter)
                <form method="post" action="{{ route('mes.quality.inspections.release', $inspection) }}" class="d-flex gap-2 flex-wrap align-items-center">
                    @csrf
                    <input name="release_remark" class="form-control form-control-sm" style="max-width:420px" placeholder="放行备注（可选）">
                    <button class="btn btn-sm btn-primary">复核放行</button>
                </form>
            @elseif ($isSubmitter)
                <div class="text-danger" style="font-size:12px">提交人不能放行自己提交的 OQC，请由 QE 账号复核。</div>
            @else
                <div style="font-size:12px; color:#8a97a8">当前账号无 OQC 放行权限，请使用 QE 账号复核。</div>
            @endif
        </div>
    @endif

    @if ($done && $inspection->result === 'fail')
        <div class="mes-card" style="margin-top:14px; border-left:4px solid #c92a2a">
            <div style="font-weight:600; color:#a61e4d; margin-bottom:6px">这张单判了不合格</div>
            <div style="font-size:13px; color:#4a5568">
                下一步到
                <a href="{{ route('mes.quality.defects.index') }}" style="color:#16233f; font-weight:600">不良记录</a>
                登记不良数量与处置方式（返工 / 报废），返工可一键转成一张返工工单。
            </div>
        </div>
    @endif
@endsection
