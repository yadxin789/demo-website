@extends('mes::layouts.app')

@section('title', '隔离登记')
@section('sub', '把批次或不良记录推进隔离区，MRB 评审前不得流入下道工序')

@section('content')
    @if (session('error'))
        <div class="alert alert-danger py-2" style="font-size:13px">{{ session('error') }}</div>
    @endif

    <div class="mes-card" style="margin-bottom:14px">
        <form method="post" action="{{ route('mes.quality.quarantines.store') }}">
            @csrf
            <div style="font-weight:600; color:#16233f; margin-bottom:10px">方式一 · 按批次隔离（成品 / 半成品 / 原料）</div>
            <div class="row g-2">
                <div class="col-md-5">
                    <label class="form-label" style="font-size:12px">批次号</label>
                    <input name="lot_no" value="{{ old('lot_no', $lotNo) }}" class="form-control form-control-sm"
                           style="font-family:ui-monospace,Consolas,monospace" placeholder="扫批次码或手输，如 LOT-20261203-001" list="lotList">
                    <datalist id="lotList">
                        @foreach ($lots as $lot)
                            <option value="{{ $lot->lot_no }}">{{ $lot->material?->code }} {{ $lot->material?->name }} · {{ $lot->qty }}{{ $lot->material?->unit }}</option>
                        @endforeach
                    </datalist>
                </div>
                <div class="col-md-2">
                    <label class="form-label" style="font-size:12px">隔离数量</label>
                    <input name="qty" type="number" step="0.001" min="0.001" value="{{ old('qty', 1) }}" class="form-control form-control-sm" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label" style="font-size:12px">隔离库位</label>
                    <input name="location" value="{{ old('location', 'RED-01') }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-3">
                    <label class="form-label" style="font-size:12px">隔离原因</label>
                    <input name="reason" value="{{ old('reason') }}" class="form-control form-control-sm" placeholder="如：整批外观划伤">
                </div>
            </div>

            <div style="border-top:1px dashed #e3e9f2; margin:16px 0"></div>

            <div style="font-weight:600; color:#16233f; margin-bottom:10px">方式二 · 从待处置不良记录隔离</div>
            <div class="row g-2">
                <div class="col-md-6">
                    <label class="form-label" style="font-size:12px">不良记录</label>
                    <select name="defect_id" class="form-select form-select-sm">
                        <option value="">不选（按批次隔离时留空）</option>
                        @foreach ($openDefects as $d)
                            <option value="{{ $d->id }}" @selected(old('defect_id') == $d->id)>
                                #{{ $d->id }} {{ $d->defect_code }} × {{ rtrim(rtrim(number_format((float) $d->qty, 3), '0'), '.') }} · {{ $d->workOrder?->order_no }} {{ $d->workOrder?->product?->name }}
                            </option>
                        @endforeach
                    </select>
                    <div style="font-size:12px; color:#8a97a8; margin-top:4px">选了不良记录时，数量以上方填的为准；同一条不良已有隔离单不会重复开。</div>
                </div>
            </div>

            <div style="margin-top:18px; display:flex; gap:8px">
                <button class="btn btn-sm btn-primary">生成隔离单</button>
                <a href="{{ route('mes.quality.quarantines.index') }}" class="btn btn-sm btn-light">返回</a>
            </div>
        </form>
    </div>

    <div class="mes-card">
        <div style="font-size:12px; color:#6b7a90; line-height:1.9">
            隔离规则：<br>
            1. 质检判不合格、或登记不良，系统会自动生成隔离单，不用在这里重复登记。<br>
            2. 批次隔离用于「整批可疑」场景（如客户退货、来料可疑），会冻结该批次数量待评审。<br>
            3. 处置结论只有 MRB 能定：返工会自动建返工工单，让步接收要写偏离说明，报废需注明责任。
        </div>
    </div>
@endsection
