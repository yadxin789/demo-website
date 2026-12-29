@extends('erp::layouts.admin')

@section('title', '期末结转模板')

@section('content')
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>期末结转模板（折旧 / 摊销 / 坏账准备 / 附加税等按月自动结转的规则）</span>
        <form class="d-flex gap-1" method="GET">
            <select name="period" class="form-select form-select-sm" onchange="this.form.submit()">
                @foreach ($periods as $p)
                    <option value="{{ $p->period_code }}" @selected($period && $period->period_code === $p->period_code)>
                        {{ $p->period_code }}（{{ $p->status === 'closed' ? '已结账' : '开放' }}）
                    </option>
                @endforeach
            </select>
            <noscript><button class="btn btn-sm btn-outline-secondary">切换</button></noscript>
        </form>
    </div>
    <div class="card-body py-2 small text-muted">
        口径：模板每期最多生成一张凭证（模板 + 期间唯一），同月重复执行幂等；金额为 0 的行自动跳过。
        执行顺序建议：先跑结转模板，再做「期末结转（损益 → 本年利润）」，最后结账。
    </div>
</div>

@if ($period)
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>{{ $period->period_code }} 本期模板执行预览</span>
        @can('finance.gl.manage')
        <form method="POST" action="{{ route('erp.finance.gl.closing-templates.run-all') }}" onsubmit="return confirm('确认一键执行本期所有适用模板？金额为 0 的会自动跳过。')">
            @csrf
            <input type="hidden" name="period" value="{{ $period->period_code }}">
            <button class="btn btn-sm btn-primary" @disabled($period->isClosed())>一键执行全部模板</button>
        </form>
        @endcan
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr><th>模板</th><th>适用频率</th><th>分录</th><th class="text-end">本期金额</th><th>状态</th><th>操作</th></tr>
            </thead>
            <tbody>
                @forelse ($preview as $row)
                <tr>
                    <td>
                        <div class="fw-semibold">{{ $row['template']->name }}</div>
                        <div class="text-muted small font-monospace">{{ $row['template']->code }}</div>
                    </td>
                    <td>{{ $row['template']->frequencyLabel() }}</td>
                    <td>
                        @if ($row['error'])
                            <span class="text-danger small">{{ $row['error'] }}</span>
                        @elseif (! $row['lines'])
                            <span class="text-muted small">本期无可结转账</span>
                        @else
                            @foreach ($row['lines'] as $line)
                                <div class="small">
                                    借 {{ $line['debit_account'] }} {{ $line['debit_name'] }}
                                    ／ 贷 {{ $line['credit_account'] }} {{ $line['credit_name'] }}
                                    <span class="text-muted">（{{ $line['summary'] }}）</span>
                                </div>
                            @endforeach
                        @endif
                    </td>
                    <td class="text-end">{{ number_format($row['total'], 2) }}</td>
                    <td>
                        @if ($row['voucher'])
                            <a href="{{ route('erp.finance.gl.vouchers.show', $row['voucher']) }}" class="font-monospace">{{ $row['voucher']->voucher_no }}</a>
                            <span class="badge bg-success ms-1">已执行</span>
                        @elseif ($row['error'])
                            <span class="badge bg-danger">配置有误</span>
                        @elseif ($row['total'] <= 0)
                            <span class="badge bg-secondary">金额为 0</span>
                        @else
                            <span class="badge bg-warning text-dark">待执行</span>
                        @endif
                    </td>
                    <td>
                        @can('finance.gl.manage')
                        <form method="POST" action="{{ route('erp.finance.gl.closing-templates.run', $row['template']) }}">
                            @csrf
                            <input type="hidden" name="period" value="{{ $period->period_code }}">
                            <button class="btn btn-sm btn-outline-primary" @disabled($period->isClosed() || $row['voucher'] || $row['error'] || $row['total'] <= 0)>执行</button>
                        </form>
                        @else
                        <span class="text-muted small">—</span>
                        @endcan
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center text-muted py-4">还没有启用且适用本期间的结转模板</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif

<div class="card mb-3">
    <div class="card-header">模板清单（共 {{ $templates->count() }} 个）</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr><th>编码</th><th>名称</th><th>频率</th><th>规则行</th><th>状态</th><th>操作</th></tr>
            </thead>
            <tbody>
                @forelse ($templates as $t)
                <tr>
                    <td class="font-monospace">{{ $t->code }}</td>
                    <td>
                        {{ $t->name }}
                        @if ($t->remark)<div class="text-muted small">{{ $t->remark }}</div>@endif
                    </td>
                    <td>{{ $t->frequencyLabel() }}</td>
                    <td>
                        @foreach ($t->lines as $line)
                            <div class="small">
                                借 {{ $line->debit_account }} ／ 贷 {{ $line->credit_account }}
                                <span class="text-muted">
                                    @if ($line->basis === 'fixed')
                                        · 固定 {{ number_format((float) $line->fixed_amount, 2) }}
                                    @else
                                        · {{ $line->source_account }} {{ $line->basisLabel() }} {{ rtrim(rtrim((string) $line->rate, '0'), '.') }}%
                                    @endif
                                </span>
                            </div>
                        @endforeach
                    </td>
                    <td><span class="badge bg-{{ $t->is_active ? 'success' : 'secondary' }}">{{ $t->is_active ? '启用' : '停用' }}</span></td>
                    <td>
                        @can('finance.gl.manage')
                        <form method="POST" action="{{ route('erp.finance.gl.closing-templates.toggle', $t) }}" class="d-inline">
                            @csrf
                            <button class="btn btn-sm btn-outline-secondary">{{ $t->is_active ? '停用' : '启用' }}</button>
                        </form>
                        @endcan
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center text-muted py-4">还没有结转模板</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@can('finance.gl.manage')
<div class="card">
    <div class="card-header">新增结转模板</div>
    <form method="POST" action="{{ route('erp.finance.gl.closing-templates.store') }}" class="card-body">
        @csrf
        <div class="row g-2 mb-2">
            <div class="col-md-3">
                <label class="form-label small">模板编码</label>
                <input name="code" class="form-control form-control-sm" required maxlength="32" placeholder="T04">
            </div>
            <div class="col-md-4">
                <label class="form-label small">模板名称</label>
                <input name="name" class="form-control form-control-sm" required maxlength="100" placeholder="无形资产摊销">
            </div>
            <div class="col-md-3">
                <label class="form-label small">适用频率</label>
                <select name="frequency" class="form-select form-select-sm">
                    <option value="monthly">每月</option>
                    <option value="quarterly">每季度末</option>
                    <option value="yearly">每年末</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small">备注</label>
                <input name="remark" class="form-control form-control-sm" maxlength="255">
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-sm align-middle mb-2">
                <thead class="table-light">
                    <tr><th>借方科目</th><th>贷方科目</th><th>取数方式</th><th>来源科目</th><th>比例(%)</th><th>固定金额</th><th>摘要</th></tr>
                </thead>
                <tbody>
                    <tr>
                        <td>
                            <select name="lines[0][debit_account]" class="form-select form-select-sm">
                                @foreach ($accounts as $a)
                                    <option value="{{ $a->account_code }}">{{ $a->account_code }} {{ $a->account_name }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td>
                            <select name="lines[0][credit_account]" class="form-select form-select-sm">
                                @foreach ($accounts as $a)
                                    <option value="{{ $a->account_code }}">{{ $a->account_code }} {{ $a->account_name }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td>
                            <select name="lines[0][basis]" class="form-select form-select-sm">
                                <option value="fixed">固定金额</option>
                                <option value="balance_rate">期末余额 × 比例</option>
                                <option value="period_rate">本期发生额 × 比例</option>
                            </select>
                        </td>
                        <td><input name="lines[0][source_account]" class="form-control form-control-sm" maxlength="32" placeholder="非固定时必填"></td>
                        <td><input name="lines[0][rate]" type="number" step="0.0001" min="0" max="100" class="form-control form-control-sm" placeholder="0.5"></td>
                        <td><input name="lines[0][fixed_amount]" type="number" step="0.01" min="0" class="form-control form-control-sm" placeholder="8000.00"></td>
                        <td><input name="lines[0][summary]" class="form-control form-control-sm" maxlength="200" placeholder="计提折旧"></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <button class="btn btn-sm btn-primary">保存模板</button>
    </form>
</div>
@endcan
@endsection