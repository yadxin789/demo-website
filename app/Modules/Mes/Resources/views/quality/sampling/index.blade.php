@extends('mes::layouts.app')

@section('title', 'AQL 抽样方案')
@section('sub', '按批量与 AQL 检索样本量、接收数和拒收数')

@section('content')
    @php
        $canManage = auth('mes')->user()?->hasPermissionTo('quality.manage', 'mes') ?? false;
        $editing = $edit !== null;
    @endphp

    <div class="mes-kpis">
        <div class="mes-kpi">
            <div class="lbl">启用方案</div>
            <div class="num">{{ $stat['plans'] }}</div>
            <div class="hint">条</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">AQL 档位</div>
            <div class="num">{{ $stat['aql_count'] }}</div>
            <div class="hint">常用 1.0 / 2.5</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">覆盖批量</div>
            <div class="num">{{ $stat['max_lot'] ? number_format((float) $stat['max_lot']) : '—' }}</div>
            <div class="hint">件以下</div>
        </div>
        <div class="mes-kpi {{ $stat['sampled'] > 0 ? 'ok' : '' }}">
            <div class="lbl">已执行抽样</div>
            <div class="num">{{ $stat['sampled'] }}</div>
            <div class="hint">张检验单 · 今日 {{ $stat['sampled_today'] }}</div>
        </div>
    </div>

    <div class="mes-card" style="margin-bottom:14px">
        <div style="display:flex; justify-content:space-between; gap:12px; align-items:flex-start; flex-wrap:wrap">
            <div>
                <div style="font-weight:600; margin-bottom:6px">抽样检索</div>
                <div style="font-size:12px; color:#8a97a8; line-height:1.7">
                    填入批量与 AQL，系统按启用方案查出样本量 n、接收数 Ac、拒收数 Re；再填样本中发现的良品/不良数即可预判整批。
                </div>
            </div>
            <form method="get" style="display:flex; gap:8px; flex-wrap:wrap; align-items:end">
                <div>
                    <label class="form-label" style="font-size:12px">批量 N</label>
                    <input name="lot" type="number" min="1" value="{{ $lot }}" class="form-control form-control-sm" style="width:120px" placeholder="如 800">
                </div>
                <div>
                    <label class="form-label" style="font-size:12px">AQL</label>
                    <select name="aql" class="form-select form-select-sm" style="width:100px">
                        <option value="">全部</option>
                        @foreach ($aqlOptions as $a)
                            <option value="{{ $a }}" @selected($aql !== null && (float) $a === (float) $aql)>{{ number_format((float) $a, 2) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" style="font-size:12px">样本不良数</label>
                    <input name="defects" type="number" min="0" value="{{ $defects }}" class="form-control form-control-sm" style="width:120px" placeholder="可选">
                </div>
                <button class="btn btn-sm btn-primary">检索</button>
                <a href="{{ route('mes.quality.sampling.index') }}" class="btn btn-sm btn-link">重置</a>
            </form>
        </div>

        @if ($lot !== null && $aql !== null)
            <div style="margin-top:14px; padding:14px; border:1px solid #e3e9f2; border-radius:10px; background:#f8fafc">
                @if ($plan)
                    <div style="display:flex; gap:20px; flex-wrap:wrap; align-items:center">
                        <div>
                            <div style="font-size:12px; color:#8a97a8">匹配方案</div>
                            <div style="font-weight:600; font-family:ui-monospace,Consolas,monospace">{{ $plan->code }}</div>
                        </div>
                        <div>
                            <div style="font-size:12px; color:#8a97a8">批量段</div>
                            <div style="font-weight:600">{{ $plan->lotRange() }}</div>
                        </div>
                        <div>
                            <div style="font-size:12px; color:#8a97a8">样本量 n</div>
                            <div style="font-weight:700; color:#1c7ed6">{{ $plan->sample_size }} 件</div>
                        </div>
                        <div>
                            <div style="font-size:12px; color:#8a97a8">接收 / 拒收</div>
                            <div style="font-weight:700">Ac {{ $plan->accept_no }} <span style="color:#a8b3c1">/</span> Re {{ $plan->reject_no }}</div>
                        </div>
                        @if ($defects !== null && $verdict)
                            <div>
                                <div style="font-size:12px; color:#8a97a8">本次判定</div>
                                <div>
                                    <span class="mes-badge {{ $verdict === 'pass' ? 'b-done' : 'b-bad' }}" style="font-size:13px">
                                        {{ $verdict === 'pass' ? '整批接收' : '整批拒收' }}
                                    </span>
                                    <span style="font-size:12px; color:#6b7a90; margin-left:6px">抽 {{ $plan->sample_size }} 件，发现 {{ $defects }} 件不良</span>
                                </div>
                            </div>
                        @endif
                    </div>
                @else
                    <div style="font-size:13px; color:#c92a2a">
                        批量 {{ number_format($lot) }} 件、AQL {{ number_format($aql, 2) }} 没有匹配的启用方案。请换 AQL 档位，或到下方维护批量段。
                    </div>
                @endif
            </div>
        @endif
    </div>

    @if ($canManage)
        <div class="mes-card" style="margin-bottom:14px; border-left:4px solid #1c7ed6">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px">
                <div style="font-weight:600">{{ $editing ? '编辑方案 ' . $edit->code : '新增抽样方案' }}</div>
                @if ($editing)
                    <a href="{{ route('mes.quality.sampling.index') }}" class="btn btn-sm btn-link">取消编辑</a>
                @endif
            </div>
            <form method="post" action="{{ $editing ? route('mes.quality.sampling.update', $edit) : route('mes.quality.sampling.store') }}">
                @csrf
                @if ($editing) @method('PUT') @endif
                <div class="row g-2">
                    <div class="col-md-2">
                        <label class="form-label" style="font-size:12px">方案编码</label>
                        <input name="code" class="form-control form-control-sm" value="{{ old('code', $edit->code ?? '') }}" placeholder="如 SP-10-16" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" style="font-size:12px">方案名称</label>
                        <input name="name" class="form-control form-control-sm" value="{{ old('name', $edit->name ?? 'AQL 1.0 · 一般检验 II') }}" required>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label" style="font-size:12px">AQL</label>
                        <input name="aql" type="number" step="0.01" min="0.01" max="10" class="form-control form-control-sm" value="{{ old('aql', $edit->aql ?? $defaults['aql']) }}" required>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label" style="font-size:12px">水平</label>
                        <select name="inspection_level" class="form-select form-select-sm">
                            @foreach (['I', 'II', 'III', 'S-1', 'S-2', 'S-3', 'S-4'] as $lv)
                                <option value="{{ $lv }}" @selected(old('inspection_level', $edit->inspection_level ?? 'II') === $lv)>{{ $lv }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label" style="font-size:12px">批量下限</label>
                        <input name="lot_min" type="number" min="1" class="form-control form-control-sm" value="{{ old('lot_min', $edit->lot_min ?? $defaults['lot_min']) }}" required>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label" style="font-size:12px">批量上限</label>
                        <input name="lot_max" type="number" min="1" class="form-control form-control-sm" value="{{ old('lot_max', $edit->lot_max ?? $defaults['lot_max']) }}" placeholder="留空=以上">
                    </div>
                    <div class="col-md-1">
                        <label class="form-label" style="font-size:12px">样本量 n</label>
                        <input name="sample_size" type="number" min="1" class="form-control form-control-sm" value="{{ old('sample_size', $edit->sample_size ?? $defaults['sample_size']) }}" required>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label" style="font-size:12px">Ac</label>
                        <input name="accept_no" type="number" min="0" class="form-control form-control-sm" value="{{ old('accept_no', $edit->accept_no ?? $defaults['accept_no']) }}" required>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label" style="font-size:12px">Re</label>
                        <input name="reject_no" type="number" min="1" class="form-control form-control-sm" value="{{ old('reject_no', $edit->reject_no ?? $defaults['reject_no']) }}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" style="font-size:12px">依据</label>
                        <input name="standard" class="form-control form-control-sm" value="{{ old('standard', $edit->standard ?? 'GB/T 2828.1-2012') }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" style="font-size:12px">备注</label>
                        <input name="note" class="form-control form-control-sm" value="{{ old('note', $edit->note ?? '') }}" placeholder="如客户指定/加严">
                    </div>
                    <div class="col-md-12" style="display:flex; justify-content:flex-end; margin-top:10px">
                        <button class="btn btn-sm btn-primary">{{ $editing ? '保存方案' : '创建方案' }}</button>
                    </div>
                </div>
            </form>
        </div>
    @endif

    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:12px">
            <div style="font-weight:600">
                方案表
                <span style="color:#8593a8; font-weight:400; font-size:12px">
                    @if ($aql !== null) · AQL {{ number_format($aql, 2) }} · {{ $plans->total() }} 条 @else · 共 {{ $plans->total() }} 条 @endif
                </span>
            </div>
            <div style="font-size:12px; color:#8a97a8">正常检验 · 一般水平 II · 批量段不重叠</div>
        </div>

        <table class="mes-table" style="font-size:13px">
            <thead>
            <tr>
                <th>编码</th>
                <th>AQL</th>
                <th>批量段</th>
                <th class="num">样本量 n</th>
                <th class="num">Ac / Re</th>
                <th>依据</th>
                <th>状态</th>
                <th>操作</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($plans as $p)
                <tr style="{{ $p->is_active ? '' : 'opacity:.55' }}">
                    <td style="font-family:ui-monospace,Consolas,monospace; font-size:12px">{{ $p->code }}</td>
                    <td><span class="mes-badge b-progress">{{ number_format((float) $p->aql, 2) }}</span></td>
                    <td>{{ $p->lotRange() }}</td>
                    <td class="num" style="font-weight:600">{{ $p->sample_size }}</td>
                    <td class="num"><b>{{ $p->accept_no }}</b> <span style="color:#a8b3c1">/</span> {{ $p->reject_no }}</td>
                    <td style="font-size:12px; color:#6b7a90">{{ $p->standard }} · 水平 {{ $p->inspection_level }}</td>
                    <td>
                        <span class="mes-badge {{ $p->is_active ? 'b-done' : 'b-draft' }}">{{ $p->is_active ? '启用' : '停用' }}</span>
                    </td>
                    <td>
                        @if ($canManage)
                            <a href="{{ route('mes.quality.sampling.index', ['aql' => $aql, 'edit' => $p->id]) }}" style="font-size:12px">编辑</a>
                            <form method="post" action="{{ route('mes.quality.sampling.toggle', $p) }}" style="display:inline" onsubmit="return confirm('确认切换该方案状态？')">
                                @csrf
                                <button class="btn btn-sm btn-link" style="font-size:12px; padding:0 0 0 8px">{{ $p->is_active ? '停用' : '启用' }}</button>
                            </form>
                        @else
                            <span style="color:#a8b3c1; font-size:12px">只读</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><div class="mes-empty">还没有抽样方案，先新增一条。</div></td></tr>
            @endforelse
            </tbody>
        </table>

        <div style="margin-top:14px">{{ $plans->links() }}</div>

        <div style="margin-top:14px; font-size:12px; color:#8a97a8; line-height:1.8">
            口径：AQL 是接收质量限，不是允许供货方故意交不良品；批量小于样本量时应全检。
            默认方案参考 GB/T 2828.1-2012 一般检验水平 II 的常用档，实际验收以合同/客户指定为准。
        </div>
    </div>
@endsection
