@extends('erp::layouts.admin')

@section('title', '导入六类子表')

@section('content')
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header">{{ $bom->bom_code }} · 导入 BOM</div>
            <div class="card-body">
                <form method="POST" action="{{ route('erp.bom.import.engineering.stage', $bom) }}" enctype="multipart/form-data">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label">导入到哪张子表</label>
                        <select name="category" class="form-select" required>
                            @foreach ($categories as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">选择文件（xlsx / xls / csv）</label>
                        <input type="file" name="file" class="form-control" accept=".xlsx,.xls,.csv,.txt" required>
                        <div class="form-text">单文件 10 MB 以内，最多导入 3000 行；首行必须是表头。</div>
                    </div>
                    <button class="btn btn-primary">上传并解析</button>
                    <a href="{{ route('erp.bom.projects.show', $bom) }}" class="btn btn-light">取消</a>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header">支持的来源</div>
            <div class="card-body small text-muted">
                <p class="mb-2"><strong>电子料</strong>：Altium Designer、KiCad、OrCAD / Allegro、PADS、立创EDA、Xpedition。</p>
                <p class="mb-2"><strong>塑胶 / 五金</strong>：SolidWorks、PTC Creo、Siemens NX、Autodesk Inventor、AutoCAD。</p>
                <p class="mb-2"><strong>其他</strong>：通用表格（列名按别名识别）。</p>
                <hr>
                <p class="mb-1">流程：上传 → 识别来源与列对位 → 预览归类 → 确认入库。</p>
                <p class="mb-0">列名对不上时可以手动指定；没对上的列原样存进扩展属性，不会丢。</p>
            </div>
        </div>
    </div>
</div>
@endsection
