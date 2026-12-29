@extends('erp::layouts.admin')

@section('title', '导入预览')

@section('content')
@if (! empty($missing))
    <div class="alert alert-warning">
        {{ $message ?? '导入文件已过期，请重新上传。' }}
        <a href="{{ route('erp.bom.import.engineering.create', $bom) }}" class="alert-link">重新上传</a>
    </div>
@else
    <div class="card mb-3">
        <div class="card-body d-flex flex-wrap justify-content-between gap-2">
            <div class="small">
                文件：<strong>{{ $file['name'] }}</strong> · 共 {{ $info['total'] }} 行 · 识别来源
                <span class="badge bg-primary">{{ $info['tool_label'] }}</span>
                · 导入子表 <span class="badge bg-secondary">{{ $categories[$category] }}</span>
            </div>
            <form class="d-flex gap-2" method="GET" action="{{ route('erp.bom.import.engineering.preview', ['bom' => $bom, 'token' => $token]) }}">
                <select name="category" class="form-select form-select-sm" style="width: 140px">
                    @foreach ($categories as $key => $label)
                        <option value="{{ $key }}" @selected($category === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="tool" class="form-select form-select-sm" style="width: 180px">
                    @foreach ($profiles as $key => $profile)
                        <option value="{{ $key }}" @selected($info['tool'] === $key)>{{ $profile['label'] }}</option>
                    @endforeach
                </select>
                <button class="btn btn-outline-secondary btn-sm">重新识别</button>
            </form>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header">列对位</div>
                <div class="card-body p-0">
                    <form method="GET" action="{{ route('erp.bom.import.engineering.preview', ['bom' => $bom, 'token' => $token]) }}">
                        <input type="hidden" name="category" value="{{ $category }}">
                        <input type="hidden" name="tool" value="{{ $info['tool'] }}">
                        <table class="table table-sm mb-0">
                            <thead class="table-light"><tr><th>目标字段</th><th>来源列</th></tr></thead>
                            <tbody>
                                @foreach ($info['mapping'] as $key => $header)
                                    <tr>
                                        <td class="small font-monospace">{{ $key }}</td>
                                        <td>
                                            <select name="mapping[{{ $key }}]" class="form-select form-select-sm">
                                                <option value="">（不导入）</option>
                                                @foreach ($info['headers'] as $column)
                                                    <option value="{{ $column }}" @selected($header === $column)>{{ $column }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <div class="p-2 border-top d-flex justify-content-between align-items-center">
                            <span class="small text-muted">
                                未映射列：{{ count($info['unmapped']) }} · 缺失字段：{{ count($info['missing']) }}
                            </span>
                            <button class="btn btn-outline-primary btn-sm">应用</button>
                        </div>
                    </form>
                    @if ($info['unmapped'] !== [])
                        <div class="p-2 small text-muted">
                            原样保留：{{ implode('、', array_slice($info['unmapped'], 0, 12)) }}{{ count($info['unmapped']) > 12 ? '…' : '' }}
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card">
                <div class="card-header">预览（前 {{ count($info['preview']) }} 行，共 {{ $info['total'] }} 行）</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead class="table-light"><tr><th>行</th><th>位号/料号</th><th>名称</th><th>数量</th><th>归类</th></tr></thead>
                        <tbody>
                            @foreach ($info['preview'] as $row)
                                <tr>
                                    <td class="small text-muted">{{ $row['_row'] }}</td>
                                    <td class="small font-monospace">
                                        {{ \Illuminate\Support\Str::limit((string) ($row['designator'] ?? $row['part_number'] ?? ''), 24) }}
                                    </td>
                                    <td class="small">{{ \Illuminate\Support\Str::limit((string) ($row['value'] ?? $row['name'] ?? ''), 28) }}</td>
                                    <td class="small">{{ $row['quantity'] ?? 1 }}</td>
                                    <td class="small">{{ $row['_subcategory_label'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-body">
                    <form method="POST" action="{{ route('erp.bom.import.engineering.confirm', ['bom' => $bom, 'token' => $token]) }}">
                        @csrf
                        <input type="hidden" name="category" value="{{ $category }}">
                        <input type="hidden" name="tool" value="{{ $info['tool'] }}">
                        @foreach ($info['mapping'] as $key => $header)
                            <input type="hidden" name="mapping[{{ $key }}]" value="{{ $header }}">
                        @endforeach
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="create_materials" value="1" id="createMaterials" checked>
                            <label class="form-check-label small" for="createMaterials">
                                未匹配到内部料号时自动建料号（按编码规则生成，先建物料再挂 BOM）
                            </label>
                        </div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-primary">确认导入</button>
                            <a href="{{ route('erp.bom.import.engineering.create', $bom) }}" class="btn btn-light">重新上传</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endif
@endsection
