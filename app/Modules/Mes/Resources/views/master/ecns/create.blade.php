@extends('mes::layouts.app')

@section('title', '新建工程变更 ECN')
@section('sub', '登记变更原因与影响范围，再逐条添加 BOM / 工序变更')

@section('content')
    <div class="mes-card">
        <div style="font-size:13px; margin-bottom:12px">
            <a href="{{ route('mes.master.ecns.index') }}" style="color:#0d6efd">← 返回 ECN 列表</a>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
        @endif

        <form method="post" action="{{ route('mes.master.ecns.store') }}" class="row g-3">
            @csrf
            <div class="col-md-8">
                <label class="form-label">变更标题</label>
                <input name="title" class="form-control" value="{{ old('title') }}" placeholder="例：TC-200 主板换用料 + 增加老化测试工序" required>
            </div>
            <div class="col-md-4">
                <label class="form-label">变更类型</label>
                <select name="type" class="form-select" id="ecnType" required>
                    @foreach (\App\Modules\Mes\Models\Ecn::TYPES as $key => $label)
                        <option value="{{ $key }}" @selected(old('type', 'both') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-8">
                <label class="form-label">产品</label>
                <select name="product_material_id" class="form-select" id="ecnProduct" required>
                    <option value="">请选择</option>
                    @foreach ($products as $p)
                        <option value="{{ $p->id }}" @selected(old('product_material_id', $presetProduct) == $p->id)>
                            {{ $p->code }} · {{ $p->name }}（{{ $p->category === 'finished' ? '成品' : '半成品' }}）
                        </option>
                    @endforeach
                </select>
                <div id="versionHint" style="margin-top:6px; font-size:12px; color:#8a97a8">选择产品后显示当前生效的 BOM / 工艺版本。</div>
            </div>
            <div class="col-md-4">
                <label class="form-label">计划生效日</label>
                <input type="date" name="effective_at" class="form-control" value="{{ old('effective_at', now()->toDateString()) }}">
                <div style="font-size:12px; color:#8a97a8; margin-top:4px">到这天之后才能点「生效」。</div>
            </div>

            <div class="col-md-6">
                <label class="form-label">变更原因</label>
                <textarea name="reason" class="form-control" rows="3" placeholder="客户要求 / 工艺优化 / 降本 / 来料替代…">{{ old('reason') }}</textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label">变更内容说明</label>
                <textarea name="change_desc" class="form-control" rows="3" placeholder="改了什么、为什么改">{{ old('change_desc') }}</textarea>
            </div>
            <div class="col-12">
                <label class="form-label">影响范围（人工补充）</label>
                <textarea name="impact_note" class="form-control" rows="2" placeholder="涉及在制工单、库存旧料处理、客户通知等">{{ old('impact_note') }}</textarea>
            </div>

            <div class="col-12" style="display:flex; gap:10px">
                <button class="btn btn-primary">创建并登记变更行</button>
                <a href="{{ route('mes.master.ecns.index') }}" class="btn btn-outline-secondary">取消</a>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
<script>
const boms = @json($activeBoms);
const routings = @json($activeRoutings);
const productSelect = document.getElementById('ecnProduct');
const hint = document.getElementById('versionHint');

function refreshHint() {
    const id = productSelect.value;
    const b = boms[id];
    const r = routings[id];
    if (!id) { hint.textContent = '选择产品后显示当前生效的 BOM / 工艺版本。'; return; }
    const parts = [];
    parts.push(b ? ('BOM ' + b.code + ' · ' + b.version) : 'BOM：无生效版本');
    parts.push(r ? ('工艺 ' + r.code + ' · ' + r.version) : '工艺：无生效版本');
    hint.textContent = '当前生效：' + parts.join(' ｜ ');
}
productSelect.addEventListener('change', refreshHint);
refreshHint();
</script>
@endpush
