@extends('mes::layouts.app')

@section('title', '扫码采集')
@section('sub', '扫码枪 / 摄像头 / 手输，扫工单号、批次号或物料编码')

@push('styles')
<style>
    .sc-grid { display:grid; grid-template-columns: 1.05fr .95fr; gap:14px; align-items:start; }
    @media (max-width: 992px) { .sc-grid { grid-template-columns: 1fr; } }
    .sc-cam { position:relative; background:#0b1220; border-radius:12px; overflow:hidden; aspect-ratio: 4 / 3; }
    .sc-cam video { width:100%; height:100%; object-fit:cover; display:block; }
    .sc-cam .hint { position:absolute; left:12px; bottom:12px; color:#cfe1ff; font-size:12px; background:rgba(6,12,24,.62); padding:4px 8px; border-radius:6px; }
    .sc-cam .frame { position:absolute; inset:16% 12%; border:2px dashed rgba(120,190,255,.7); border-radius:10px; pointer-events:none; }
    .sc-code { font-family:ui-monospace,Consolas,monospace; font-size:20px; height:52px; }
    .sc-result { border:1px solid #e3e9f2; border-radius:12px; padding:16px; background:#fff; }
    .sc-result.ok { border-color:#b7e0c3; background:#f6fcf8; }
    .sc-result.bad { border-color:#f2c2c2; background:#fff8f8; }
    .sc-kv { display:grid; grid-template-columns: 96px 1fr; gap:6px 10px; font-size:13px; margin-top:10px; }
    .sc-kv .k { color:#6b7a90; }
    .sc-kv .v { color:#16233f; font-weight:600; }
    .sc-actions { display:flex; gap:8px; flex-wrap:wrap; margin-top:14px; }
    .sc-bind { display:flex; gap:8px; flex-wrap:wrap; align-items:center; }
    .sc-log tr td { vertical-align:middle; }
</style>
@endpush

@section('content')
    @if (session('status'))
        <div class="alert alert-success py-2" style="font-size:13px">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger py-2" style="font-size:13px">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger py-2" style="font-size:13px">{{ $errors->first() }}</div>
    @endif
    <div class="mes-kpis">
        <div class="mes-kpi ok">
            <div class="lbl">今日扫码</div>
            <div class="num">{{ $stat['today'] }}<small>次</small></div>
            <div class="hint">含解析与业务带入</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">工单码</div>
            <div class="num">{{ $stat['orders'] }}</div>
            <div class="hint">扫工单号去报工</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">批次码</div>
            <div class="num">{{ $stat['lots'] }}</div>
            <div class="hint">可查追溯 / 入库</div>
        </div>
        <div class="mes-kpi orange">
            <div class="lbl">物料码</div>
            <div class="num">{{ $stat['materials'] }}</div>
            <div class="hint">看库存 / 去领料</div>
        </div>
    </div>

    <div class="sc-grid">
        <div class="mes-card">
            <div style="font-weight:600; margin-bottom:10px">扫码</div>

            <form method="get" action="{{ route('mes.scan.index') }}" id="scanForm" style="display:flex; gap:8px; flex-wrap:wrap">
                <input type="text" name="code" id="scanInput" class="form-control sc-code" style="flex:1; min-width:220px"
                       value="{{ $code }}" placeholder="扫码枪扫这里，或手输 WO-/LOT-/物料编码" autocomplete="off" autofocus>
                <select name="type" class="form-select" style="width:132px">
                    <option value="">自动识别</option>
                    <option value="WO" @selected(str_starts_with($code, 'WO:'))>工单</option>
                    <option value="LOT" @selected(str_starts_with($code, 'LOT:'))>批次</option>
                    <option value="MAT" @selected(str_starts_with($code, 'MAT:'))>物料</option>
                </select>
                <button class="btn btn-primary" style="min-width:96px">解析</button>
            </form>

            <div style="display:flex; gap:8px; align-items:center; margin:12px 0 8px">
                <button type="button" class="btn btn-sm btn-outline-primary" id="camStart">
                    <i class="fa-solid fa-camera"></i> 开摄像头扫码
                </button>
                <button type="button" class="btn btn-sm btn-light d-none" id="camStop">停止</button>
                <span class="mini" id="camTip">摄像头需要浏览器授权；没摄像头直接用扫码枪或手输。</span>
            </div>

            <div class="sc-cam d-none" id="camWrap">
                <video id="camVideo" playsinline muted></video>
                <div class="frame"></div>
                <div class="hint" id="camHint">把二维码/条形码放进取景框</div>
            </div>

            <div class="mini" style="margin-top:10px; line-height:1.9">
                支持三种码：<b>工单号</b>（如 MO-2026-0001）、<b>批次号</b>（LOT-…）、<b>物料编码</b>（M-…）。
                码里带 <code>WO:</code> / <code>LOT:</code> / <code>MAT:</code> 前缀会自动识别，二维码里是 JSON 也能解。
            </div>
        </div>

        <div>
            @if ($hit)
                <div class="sc-result {{ $hit['ok'] ? 'ok' : 'bad' }}">
                    <div style="display:flex; justify-content:space-between; gap:10px; align-items:flex-start">
                        <div>
                            <div style="font-size:18px; font-weight:700; color:#16233f">{{ $hit['label'] }}</div>
                            <div class="mini" style="margin-top:4px">{{ $hit['sub'] }}</div>
                        </div>
                        <span class="mes-badge {{ $hit['ok'] ? 'b-ok' : 'b-defect' }}">
                            {{ ['work_order' => '工单', 'lot' => '批次', 'material' => '物料'][$hit['code_type']] ?? '未识别' }}
                        </span>
                    </div>

                    <div class="mini" style="margin-top:10px">{{ $hit['message'] }}</div>

                    @if ($hit['code_type'] === 'work_order' && ! empty($hit['payload']['pending_operations']))
                        <div class="sc-kv">
                            <div class="k">待做工序</div>
                            <div class="v">
                                @foreach ($hit['payload']['pending_operations'] as $op)
                                    <div>{{ $op['op_no'] }} {{ $op['op_name'] }} · 剩 {{ rtrim(rtrim(number_format($op['remain'], 3), '0'), '.') }}</div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if ($hit['code_type'] === 'lot')
                        <div class="sc-kv">
                            <div class="k">数量</div>
                            <div class="v">{{ rtrim(rtrim(number_format((float) ($hit['payload']['qty'] ?? 0), 3), '0'), '.') }} {{ $hit['payload']['unit'] ?? '' }}</div>
                            <div class="k">所属工单</div>
                            <div class="v">{{ $hit['payload']['work_order'] ?? '—' }}</div>
                            <div class="k">父批次</div>
                            <div class="v">{{ $hit['payload']['parent_lot_no'] ?? '未绑定' }}</div>
                            <div class="k">生产日期</div>
                            <div class="v">{{ $hit['payload']['produced_at'] ?? '—' }}</div>
                        </div>
                    @endif

                    @if ($hit['code_type'] === 'material')
                        <div class="sc-kv">
                            <div class="k">物料名称</div>
                            <div class="v">{{ $hit['payload']['name'] ?? '' }}</div>
                            <div class="k">规格</div>
                            <div class="v">{{ $hit['payload']['spec'] ?? '—' }}</div>
                            <div class="k">当前库存</div>
                            <div class="v">{{ rtrim(rtrim(number_format((float) ($hit['payload']['stock_qty'] ?? 0), 3), '0'), '.') }} {{ $hit['payload']['unit'] ?? '' }}</div>
                            <div class="k">安全库存</div>
                            <div class="v">{{ rtrim(rtrim(number_format((float) ($hit['payload']['safety_stock'] ?? 0), 3), '0'), '.') }}
                                @if (! empty($hit['payload']['below_safety']))
                                    <span class="mes-badge b-defect" style="margin-left:6px">低于安全库存</span>
                                @endif
                            </div>
                        </div>
                    @endif

                    <div class="sc-actions">
                        @if ($hit['ok'] && $hit['code_type'] === 'work_order')
                            <a class="btn btn-sm btn-primary" href="{{ route('mes.my-tasks.index', ['scan' => $hit['code']]) }}">
                                <i class="fa-solid fa-person-digging"></i> 去报工
                            </a>
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.work-orders.show', $hit['ref_id']) }}">看工单</a>
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.receipts.index', ['scan' => 'WO:' . $hit['code']]) }}">去入库</a>
                        @elseif ($hit['ok'] && $hit['code_type'] === 'lot')
                            <a class="btn btn-sm btn-primary" href="{{ route('mes.trace.show', $hit['code']) }}">
                                <i class="fa-solid fa-barcode"></i> 查追溯
                            </a>
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.receipts.index', ['scan' => 'LOT:' . $hit['code']]) }}">去入库</a>
                            @if (! empty($hit['payload']['work_order']))
                                <a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.my-tasks.index', ['scan' => $hit['payload']['work_order']]) }}">去报工</a>
                            @endif
                        @elseif ($hit['ok'] && $hit['code_type'] === 'material')
                            <a class="btn btn-sm btn-primary" href="{{ route('mes.issues.index', ['scan' => $hit['code']]) }}">
                                <i class="fa-solid fa-boxes-stacked"></i> 去领料发料
                            </a>
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.master.materials.index', ['q' => $hit['code']]) }}">看物料</a>
                        @endif
                        <a class="btn btn-sm btn-light" href="{{ route('mes.scan.index') }}">清空</a>
                    </div>
                </div>
            @else
                <div class="sc-result">
                    <div style="font-weight:600; color:#16233f">扫一个码开始</div>
                    <div class="mini" style="margin-top:8px; line-height:1.9">
                        解析成功后这里会显示命中对象和下一步动作：<br>
                        · 工单码 → 去报工 / 看工单 / 去入库<br>
                        · 批次码 → 查追溯 / 去入库 / 绑定父批次<br>
                        · 物料码 → 去领料发料 / 看库存
                    </div>
                </div>
            @endif

            <div class="mes-card" style="margin-top:14px">
                <div style="font-weight:600; margin-bottom:10px">父子批次绑定</div>
                <div class="mini" style="margin-bottom:10px">把成品批次挂到主要组成件的批次上，追溯链就串起来了。两个码都必须是已存在的批次号。</div>
                <form method="post" action="{{ route('mes.scan.bind') }}" class="sc-bind">
                    @csrf
                    <input type="text" name="parent_code" class="form-control form-control-sm" style="width:200px" placeholder="父批次（原料 LOT-…）" value="{{ old('parent_code') }}" required>
                    <i class="fa-solid fa-arrow-right-long" style="color:#8a97a8"></i>
                    <input type="text" name="child_code" class="form-control form-control-sm" style="width:200px" placeholder="子批次（成品 LOT-…）" value="{{ old('child_code') }}" required>
                    <button class="btn btn-sm btn-primary">绑定</button>
                </form>
                @if ($recentLots->isNotEmpty())
                    <div class="mini" style="margin-top:10px">
                        最近批次：
                        @foreach ($recentLots as $lot)
                            <a href="{{ route('mes.scan.index', ['code' => 'LOT:' . $lot->lot_no]) }}" style="margin-right:10px">{{ $lot->lot_no }}</a>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="mes-card" style="margin-top:14px">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px">
            <div style="font-weight:600">最近扫码</div>
            <div class="mini">解析与业务带入都会留痕，可供追溯与审计</div>
        </div>
        <table class="mes-table sc-log">
            <thead>
            <tr><th>时间</th><th>码值</th><th>类型</th><th>动作</th><th>命中对象</th><th>操作人</th></tr>
            </thead>
            <tbody>
            @forelse ($recent as $e)
                <tr>
                    <td class="mini">{{ $e->created_at?->format('m-d H:i:s') }}</td>
                    <td style="font-family:ui-monospace,Consolas,monospace">{{ $e->code }}</td>
                    <td>
                        <span class="mes-badge {{ ['work_order' => 'b-ok', 'lot' => 'b-progress', 'material' => 'b-released'][$e->code_type] ?? 'b-draft' }}">
                            {{ ['work_order' => '工单', 'lot' => '批次', 'material' => '物料'][$e->code_type] ?? '未识别' }}
                        </span>
                    </td>
                    <td class="mini">{{ ['resolve' => '工作台解析', 'lookup' => '业务带入', 'bind' => '批次绑定'][$e->action] ?? $e->action }}</td>
                    <td class="mini">{{ $e->payload['order_no'] ?? $e->payload['lot_no'] ?? $e->payload['material_code'] ?? ($e->payload['child'] ?? '—') }}</td>
                    <td class="mini">{{ $e->user?->name ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="mes-empty">还没有扫码记录，扫一个试试。</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection

@push('scripts')
<script src="{{ asset('assets/mes/vendor/jsqr/jsQR.js') }}"></script>
<script>
(function () {
    const input = document.getElementById('scanInput');
    const form = document.getElementById('scanForm');
    const wrap = document.getElementById('camWrap');
    const video = document.getElementById('camVideo');
    const startBtn = document.getElementById('camStart');
    const stopBtn = document.getElementById('camStop');
    const tip = document.getElementById('camTip');
    let stream = null, raf = 0, canvas = document.createElement('canvas'), ctx = canvas.getContext('2d', { willReadFrequently: true });

    async function startCam() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            tip.textContent = '当前浏览器不支持摄像头（需要 https 或 localhost）。';
            return;
        }
        try {
            stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
            video.srcObject = stream;
            await video.play();
            wrap.classList.remove('d-none');
            stopBtn.classList.remove('d-none');
            tip.textContent = '正在识别…';
            tick();
        } catch (e) {
            tip.textContent = '摄像头打开失败：' + (e && e.message ? e.message : e);
        }
    }

    function stopCam() {
        cancelAnimationFrame(raf);
        if (stream) { stream.getTracks().forEach(t => t.stop()); stream = null; }
        wrap.classList.add('d-none');
        stopBtn.classList.add('d-none');
        tip.textContent = '已停止。';
    }

    function tick() {
        if (!stream) return;
        if (video.readyState === video.HAVE_ENOUGH_DATA) {
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
            const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
            const found = (typeof jsQR === 'function') ? jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' }) : null;
            if (found && found.data) {
                input.value = found.data;
                stopCam();
                form.submit();
                return;
            }
        }
        raf = requestAnimationFrame(tick);
    }

    startBtn && startBtn.addEventListener('click', startCam);
    stopBtn && stopBtn.addEventListener('click', stopCam);

    // 扫码枪行为：扫完通常带回车，这里兜底提交
    input && input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); form.submit(); }
    });
})();
</script>
@endpush
