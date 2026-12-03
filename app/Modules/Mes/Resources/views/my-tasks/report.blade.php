@extends('mes::layouts.app')

@section('title', '移动报工 · ' . $op->op_name)
@section('sub', '手机 / 平板大按钮报工，断网自动暂存')
@section('body_class', 'mes-mobile-report-page')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/mes/mobile-report.css') }}">
@endpush

@section('content')
    <div class="mr-wrap">
        <div class="mr-statusline">
            <span class="mes-connectivity" data-mes-connectivity>在线</span>
            <button type="button" class="mes-queue-button" data-mes-queue-button>
                <i class="fa-solid fa-cloud-arrow-up"></i> 离线队列 <b data-mes-queue-count>0</b>
            </button>
            <span class="mini">断网也可继续报工，先存本机，联网后自动补传</span>
        </div>
        <div class="mes-mobile-banner" data-mes-offline-banner hidden></div>

        <div class="mes-card" style="margin-bottom:14px">
            <div style="font-family:ui-monospace,Consolas,monospace; font-size:13px; color:#6b7a90">
                <a href="{{ route('mes.work-orders.show', $order) }}" style="color:#6b7a90">{{ $order->order_no }}</a>
                · {{ $order->product?->name }}
                · {{ $op->workCenter?->name }}
            </div>
            <div style="font-size:24px; font-weight:700; color:#16233f; margin:6px 0 2px">
                {{ $op->op_no }} {{ $op->op_name }}
            </div>
            <div style="font-size:13px; color:#4a5568">
                计划 <b data-mes-op-plan>{{ rtrim(rtrim(number_format((float) $op->plan_qty, 3), '0'), '.') }}</b> 件
                · 已做 <b data-mes-op-done>{{ rtrim(rtrim(number_format((float) $op->done_qty, 3), '0'), '.') }}</b> 件
                · 还剩 <b style="color:#a25c00" data-mes-op-remain>{{ rtrim(rtrim(number_format($remain, 3), '0'), '.') }}</b> 件
                · <span class="mes-badge {{ $op->status === 'in_progress' ? 'b-progress' : 'b-released' }}" data-mes-op-status>
                    {{ $op->status === 'done' ? '已完成' : ($op->status === 'in_progress' ? '进行中' : '待开工') }}
                </span>
            </div>
            <div class="task-bar" style="margin-top:10px">
                @php $pct = (float) $op->plan_qty > 0 ? min(100, (int) round((float) $op->done_qty / (float) $op->plan_qty * 100)) : 0; @endphp
                <i data-mes-op-bar style="width:{{ $pct }}%; background:{{ $pct >= 100 ? '#2f9e44' : '#f08c00' }}"></i>
            </div>
            <div class="mr-metrics">
                <div class="mr-metric"><span>本单未完成</span><b data-mes-op-remain>{{ rtrim(rtrim(number_format($remain, 3), '0'), '.') }}</b></div>
                <div class="mr-metric"><span>最近班次</span><b style="font-size:14px">{{ $currentShiftId ? ($shifts->firstWhere('id', $currentShiftId)?->name ?? '未排班') : '未排班' }}</b></div>
            </div>
        </div>

        <form method="post" action="{{ route('mes.work-orders.operations.report', [$order, $op]) }}"
              class="mes-card" data-mes-mobile-form data-submit-url="{{ route('mes.my-tasks.report-json', $op) }}">
            @csrf
            <input type="hidden" name="from" value="my">

            <div class="row g-3">
                <div class="col-6">
                    <div class="mr-label">合格数</div>
                    <input name="ok_qty" type="number" step="1" min="0" class="form-control mr-input"
                           value="{{ (int) $remain }}" inputmode="numeric" enterkeyhint="done">
                    <div class="mr-qty-tools">
                        <button type="button" data-mes-qty="ok_qty" data-fill="remain" data-remain="{{ (int) $remain }}">全部剩余</button>
                        <button type="button" data-mes-qty="ok_qty" data-step="-10">−10</button>
                        <button type="button" data-mes-qty="ok_qty" data-step="10">+10</button>
                        <button type="button" data-mes-qty="ok_qty" data-fill="zero">清零</button>
                    </div>
                </div>
                <div class="col-6">
                    <div class="mr-label">不良数</div>
                    <input name="defect_qty" type="number" step="1" min="0" class="form-control mr-input" value="0" inputmode="numeric">
                    <div class="mr-qty-tools">
                        <button type="button" data-mes-qty="defect_qty" data-fill="zero">清零</button>
                        <button type="button" data-mes-qty="defect_qty" data-step="1">+1</button>
                        <button type="button" data-mes-qty="defect_qty" data-step="5">+5</button>
                    </div>
                </div>
                <div class="col-6">
                    <div class="mr-label">工时（分钟）</div>
                    <input name="minutes" type="number" step="1" min="0" max="1440" class="form-control mr-input" value="60" inputmode="numeric">
                </div>
                <div class="col-6">
                    <div class="mr-label">班次</div>
                    <select name="shift_id" class="form-select mr-input" required>
                        <option value="">请选择</option>
                        @foreach ($shifts as $s)
                            <option value="{{ $s->id }}" @selected($currentShiftId ? (int) $currentShiftId === (int) $s->id : $loop->first)>{{ $s->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <div class="mr-label">备注（可不填）</div>
                    <input name="remark" class="form-control" style="height:46px" placeholder="换模、缺料、设备异常等" maxlength="200">
                </div>
            </div>

            <div style="font-size:12px; color:#8a97a8; margin:12px 0 0; line-height:1.8">
                合格数与不良数不能都是 0；累计完成不允许超过计划的 120%。<br>
                在线直接入账；断网自动暂存本机，恢复网络后按顺序补传，重复同步不会重复累加。
            </div>

            <div class="mr-form-error" data-mes-form-error hidden></div>
            <div class="mr-form-success" data-mes-form-success hidden></div>

            <div class="mr-form-actions">
                <a class="btn btn-outline-secondary btn-back" href="{{ route('mes.my-tasks.index') }}">返回</a>
                <button class="btn btn-primary mr-submit" type="submit" data-mes-submit data-label="提交报工">提交报工</button>
            </div>
        </form>

        @if ($recent->isNotEmpty())
            <div class="mes-card" style="margin-top:14px">
                <div style="font-weight:600; margin-bottom:8px">这道工序最近 {{ $recent->count() }} 笔</div>
                <table class="mes-table" style="font-size:13px">
                    <thead><tr><th>时间</th><th class="num">合格</th><th class="num">不良</th><th class="num">工时</th></tr></thead>
                    <tbody>
                    @foreach ($recent as $r)
                        <tr>
                            <td style="font-family:ui-monospace,Consolas,monospace">{{ $r->reported_at?->format('m-d H:i') }}</td>
                            <td class="num" style="color:#227a39">{{ rtrim(rtrim(number_format((float) $r->ok_qty, 3), '0'), '.') }}</td>
                            <td class="num" style="color:{{ (float) $r->defect_qty > 0 ? '#c92a2a' : '#a8b3c1' }}">{{ rtrim(rtrim(number_format((float) $r->defect_qty, 3), '0'), '.') }}</td>
                            <td class="num">{{ $r->minutes }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection

@push('scripts')
<script>
window.MES_MOBILE_REPORT = {
    page: 'report',
    csrf: @json(csrf_token()),
    submitUrl: @json(route('mes.my-tasks.report-json', $op)),
    redirectUrl: @json(route('mes.my-tasks.index')),
    operation: {
        id: {{ (int) $op->id }},
        label: @json($op->op_no . ' ' . $op->op_name),
        order_no: @json($order->order_no)
    }
};
</script>
<script src="{{ asset('assets/mes/mobile-report.js') }}"></script>
@endpush
