<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>BOM 标签 · {{ $bom->bom_code }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 12px; font-family: "Microsoft YaHei", "PingFang SC", Arial, sans-serif; background: #f4f5f7; }
        .toolbar { display: flex; gap: 8px; align-items: center; margin-bottom: 12px; }
        .toolbar a, .toolbar form button { border: 1px solid #ced4da; background: #fff; border-radius: 4px; padding: 4px 10px; font-size: 12px; cursor: pointer; text-decoration: none; color: #212529; }
        .grid { display: flex; flex-wrap: wrap; gap: 8px; }
        .label { width: 70mm; height: 50mm; background: #fff; border: 1px dashed #adb5bd; padding: 3mm; display: flex; flex-direction: column; justify-content: space-between; }
        .label .top { display: flex; justify-content: space-between; font-size: 10px; color: #6c757d; }
        .label .name { font-size: 13px; font-weight: 700; line-height: 1.2; }
        .label .spec { font-size: 10px; color: #495057; height: 12mm; overflow: hidden; }
        .label .code { font-family: "Courier New", monospace; font-size: 12px; letter-spacing: .5px; }
        .label .bottom { display: flex; justify-content: space-between; align-items: flex-end; font-size: 10px; color: #495057; }
        .label svg { max-width: 100%; height: 12mm; }
        .label .dz { font-size: 11px; font-weight: 700; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none; }
            .label { border: none; page-break-inside: avoid; }
            @page { size: A4; margin: 6mm; }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <strong style="font-size: 13px">{{ $bom->bom_code }} v{{ $bom->version }} · {{ $labels ? count($labels) : 0 }} 张标签</strong>
    <a href="{{ route('erp.bom.labels', ['bom' => $bom, 'copies' => 1]) }}">1 份</a>
    <a href="{{ route('erp.bom.labels', ['bom' => $bom, 'copies' => 2]) }}">2 份</a>
    <a href="{{ route('erp.bom.labels', ['bom' => $bom, 'copies' => 3]) }}">3 份</a>
    <button onclick="window.print()">打印</button>
    <a href="{{ route('erp.bom.projects.show', $bom) }}">返回工程</a>
</div>

<div class="grid">
    @forelse ($labels as $label)
        <div class="label">
            <div class="top">
                <span>{{ $label['category'] }}</span>
                <span>{{ $label['bom'] }} v{{ $label['version'] }}</span>
            </div>
            <div class="name">{{ \Illuminate\Support\Str::limit($label['name'], 28) }}</div>
            <div class="spec">{{ \Illuminate\Support\Str::limit($label['spec'], 46) }}</div>
            {!! \App\Modules\Erp\Support\Barcode::svg($label['code'], 44, 1) !!}
            <div class="bottom">
                <div>
                    <div class="code">{{ $label['code'] }}</div>
                    @if ($label['designator'])
                        <div>位号 {{ $label['designator'] }}</div>
                    @endif
                </div>
                <div class="dz">用量 {{ rtrim(rtrim(number_format((float) $label['qty'], 4, '.', ''), '0'), '.') }}</div>
            </div>
        </div>
    @empty
        <p>该工程没有可打印的条目。</p>
    @endforelse
</div>
</body>
</html>
