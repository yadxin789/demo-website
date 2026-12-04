@extends('mes::layouts.app')

@section('title', '文档受控 · 详情')
@section('sub', $sop->code . ' · 版本时间线与电子签名')

@push('styles')
    <style>
        .dv-head { display: flex; gap: 16px; align-items: flex-start; flex-wrap: wrap; }
        .dv-code { font-family: ui-monospace, Consolas, monospace; font-size: 12px; color: #1c5fa8; }
        .dv-title { font-size: 20px; font-weight: 700; color: #16233f; margin: 2px 0 6px; }
        .dv-meta { display: flex; gap: 18px; flex-wrap: wrap; font-size: 12px; color: #52637a; }
        .dv-meta b { color: #16233f; font-variant-numeric: tabular-nums; }
        .dv-badge { display: inline-block; padding: 2px 9px; border-radius: 999px; font-size: 11px; line-height: 1.8; }
        .dv-badge.effective { background: #e6f6ea; color: #237032; }
        .dv-badge.pending { background: #fff4e0; color: #a85700; }
        .dv-badge.draft { background: #eceff4; color: #5b6a7f; }
        .dv-badge.rejected { background: #ffe9ef; color: #b0254d; }
        .dv-badge.obsolete { background: #f0f1f4; color: #8a97a8; }
        .dv-badge.warn { background: #fde8e8; color: #b02a2a; }
        .dv-kpi { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 10px; }
        .dv-kpi .box { background: #f8fafd; border: 1px solid #e8eef7; border-radius: 10px; padding: 10px 12px; }
        .dv-kpi .lbl { font-size: 11px; color: #7b8899; }
        .dv-kpi .num { font-size: 18px; font-weight: 700; color: #16233f; font-variant-numeric: tabular-nums; }
        .dv-kpi .num small { font-size: 11px; font-weight: 500; color: #8a97a8; margin-left: 2px; }
        .dv-grid { display: grid; grid-template-columns: 1.4fr 1fr; gap: 14px; }
        .dv-grid > * { min-width: 0; }
        .dv-form { display: grid; gap: 8px; }
        .dv-form .row2 { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
        .dv-form .form-label { font-size: 11px; color: #6b7a90; margin-bottom: 3px; }
        .dv-form .hint { font-size: 11px; color: #8a97a8; }
        .dv-tbl-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
        .dv-tbl-wrap .mes-table { min-width: 900px; }
        .dv-mini { font-size: 11px; color: #8a97a8; }
        .dv-body { font-size: 13px; color: #33445c; line-height: 1.9; white-space: pre-wrap; background: #f8fafd; border: 1px solid #edf1f7; border-radius: 8px; padding: 10px 12px; }
        .dv-hash { font-family: ui-monospace, Consolas, monospace; font-size: 11px; color: #6b7a90; word-break: break-all; }
        .dv-tamper { background: #fde8e8; color: #b02a2a; border: 1px solid #f3bcbc; border-radius: 8px; padding: 8px 10px; font-size: 12px; }
        .dv-scroll-hint { display: none; }

        @media (max-width: 1100px) { .dv-grid { grid-template-columns: 1fr; } .dv-kpi { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 640px) {
            .dv-title { font-size: 17px; }
            .dv-tbl-wrap .mes-table { min-width: 720px; }
            .dv-scroll-hint { display: block; }
            .dv-hide-sm { display: none; }
            .dv-form .row2 { grid-template-columns: 1fr; }
        }
    </style>
@endpush

@section('content')
    @php
        $canCreate = auth('mes')->user()?->can('document.create') ?? false;
        $canSubmit = auth('mes')->user()?->can('document.submit') ?? false;
        $canApprove = auth('mes')->user()?->can('document.approve') ?? false;
        $canManage = $canCreate;
    @endphp

    <div class="mes-card">
        <div class="dv-head">
            <div style="flex:1;min-width:260px">
                <div class="dv-code">{{ $sop->code }}</div>
                <div class="dv-title">{{ $current?->title ?? $sop->title }}</div>
                <div class="dv-meta">
                    <span>工序：<b>{{ $sop->operation?->op_name ?? '—' }}</b></span>
                    <span>产品：<b>{{ $sop->operation?->routing?->product?->name ?? '—' }}</b></span>
                    @if ($current)
                        <span>生效版本：<b>{{ $current->version_no }}</b></span>
                        <span>生效日期：<b>{{ $current->effective_on?->toDateString() ?? '—' }}</b></span>
                        <span>批准人：<b>{{ $current->decided_by ?? '迁移回填' }}</b></span>
                    @else
                        <span><span class="dv-badge warn">未受控</span></span>
                    @endif
                </div>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                @if ($current)
                    <a class="btn btn-sm btn-light" href="{{ route('mes.documents.download', $current->id) }}">
                        <i class="fa-solid fa-download"></i> 下载生效版本
                    </a>
                @endif
                <a class="btn btn-sm btn-light" href="{{ route('mes.documents.index') }}">返回受控总览</a>
            </div>
        </div>

        <div class="dv-kpi" style="margin-top:14px">
            <div class="box">
                <div class="lbl">当前版本</div>
                <div class="num">{{ $current?->version_no ?? '—' }}</div>
                <div class="dv-mini">{{ $current ? $current->statusLabel() : '尚无生效版本' }}</div>
            </div>
            <div class="box">
                <div class="lbl">版本记录</div>
                <div class="num">{{ $versions->count() }}<small>条</small></div>
                <div class="dv-mini">含草稿 / 驳回 / 作废</div>
            </div>
            <div class="box">
                <div class="lbl">签名</div>
                <div class="num">{{ $current ? $current->signatures->count() : 0 }}<small>条</small></div>
                <div class="dv-mini">当前版本 · 含阅读确认</div>
            </div>
            <div class="box">
                <div class="lbl">附件指纹</div>
                <div class="num" style="font-size:14px">
                    @if (!$current || !$current->file_path)
                        <span class="dv-mini">无附件</span>
                    @elseif ($current->file_hash === null)
                        <span class="dv-badge draft">未签名</span>
                    @elseif ($integrity && $integrity['ok'])
                        <span class="dv-badge effective">一致</span>
                    @else
                        <span class="dv-badge warn">不一致</span>
                    @endif
                </div>
                <div class="dv-mini">{{ $current?->file_name ?? '正文导出 txt' }}</div>
            </div>
            <div class="box">
                <div class="lbl">我的阅读确认</div>
                <div class="num" style="font-size:15px">
                    {{ $acknowledged ? '已确认' : '未确认' }}
                </div>
                <div class="dv-mini">对当前生效版本</div>
            </div>
        </div>

        @if ($integrity && !$integrity['ok'])
            <div class="dv-tamper" style="margin-top:10px">
                <i class="fa-solid fa-triangle-exclamation"></i>
                附件内容与签名时点的指纹不一致（签名 {{ \Illuminate\Support\Str::limit($integrity['expected'], 16, '…') }} / 当前 {{ \Illuminate\Support\Str::limit((string) $integrity['actual'], 16, '…') }}），请核对文件是否被替换。
            </div>
        @endif
    </div>

    <div class="dv-grid">
        <div class="mes-card">
            <div style="font-weight:600;font-size:14px;margin-bottom:6px">版本时间线</div>
            <div class="dv-scroll-hint dv-mini" style="color:#a85700">窄屏可左右滑动表格查看全部列</div>
            <div class="dv-tbl-wrap">
                <table class="mes-table">
                    <thead>
                    <tr>
                        <th>版本</th>
                        <th>状态</th>
                        <th>改版说明</th>
                        <th class="dv-hide-sm">编制</th>
                        <th class="dv-hide-sm">提交 / 决定</th>
                        <th class="dv-hide-sm">批准人</th>
                        <th>生效日</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($versions as $v)
                        <tr>
                            <td><span class="dv-code">{{ $v->version_no }}</span></td>
                            <td><span class="dv-badge {{ $v->status }}">{{ $v->statusLabel() }}</span></td>
                            <td class="dv-mini">{{ $v->change_note ?? '—' }}</td>
                            <td class="dv-hide-sm dv-mini">{{ $v->created_by ?? '—' }}</td>
                            <td class="dv-hide-sm dv-mini">
                                {{ $v->submitted_at?->format('m-d H:i') ?? '—' }}
                                @if ($v->decided_at)<div>{{ $v->decided_at->format('m-d H:i') }}</div>@endif
                            </td>
                            <td class="dv-hide-sm dv-mini">{{ $v->decided_by ?? '—' }}</td>
                            <td class="dv-mini">{{ $v->effective_on?->toDateString() ?? '—' }}</td>
                            <td style="white-space:nowrap">
                                <a class="btn btn-sm btn-light" href="{{ route('mes.documents.download', $v->id) }}">下载</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="dv-mini" style="text-align:center;padding:18px">尚无版本记录</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            <div style="font-weight:600;font-size:14px;margin:18px 0 6px">签名记录（当前版本）</div>
            <div class="dv-tbl-wrap">
                <table class="mes-table">
                    <thead>
                    <tr>
                        <th>时间</th>
                        <th>动作</th>
                        <th>签名人</th>
                        <th class="dv-hide-sm">角色</th>
                        <th>含义声明</th>
                        <th class="dv-hide-sm">IP</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($current?->signatures ?? collect() as $sign)
                        <tr>
                            <td class="dv-mini" style="white-space:nowrap">{{ $sign->signed_at?->format('Y-m-d H:i') }}</td>
                            <td><span class="dv-badge {{ $sign->action === 'approve' ? 'effective' : ($sign->action === 'reject' ? 'rejected' : 'draft') }}">{{ $sign->actionLabel() }}</span></td>
                            <td>{{ $sign->signer_name }}</td>
                            <td class="dv-hide-sm dv-mini">{{ $sign->signer_role }}</td>
                            <td class="dv-mini">{{ $sign->meaning }}</td>
                            <td class="dv-hide-sm dv-mini">{{ $sign->ip ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="dv-mini" style="text-align:center;padding:18px">当前版本没有签名记录</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mes-card">
            <div style="font-weight:600;font-size:14px;margin-bottom:8px">受控操作</div>

            @if (!$current)
                <div class="dv-mini" style="margin-bottom:8px">该 SOP 尚未纳入受控，先建立首版并提交审批。</div>
            @endif

            @if ($canManage && !$open)
                <form class="dv-form" method="post" action="{{ route('mes.documents.versions.store', $sop) }}" enctype="multipart/form-data">
                    @csrf
                    <div class="row2">
                        <div>
                            <label class="form-label">新版本号</label>
                            <input name="version_no" class="form-control form-control-sm" value="{{ $next_version }}" maxlength="20">
                        </div>
                        <div>
                            <label class="form-label">标题</label>
                            <input name="title" class="form-control form-control-sm" value="{{ $current?->title ?? $sop->title }}" maxlength="120" required>
                        </div>
                    </div>
                    <div>
                        <label class="form-label">改版说明</label>
                        <input name="change_note" class="form-control form-control-sm" maxlength="200" placeholder="例如：补充 SPI 参数与首件确认要求">
                    </div>
                    <div>
                        <label class="form-label">正文要点</label>
                        <textarea name="content" class="form-control form-control-sm" rows="3" maxlength="2000">{{ $current?->content ?? $sop->content }}</textarea>
                    </div>
                    <div>
                        <label class="form-label">附件（PDF/图片/Office，≤10MB）</label>
                        <input type="file" name="file" class="form-control form-control-sm">
                    </div>
                    <button class="btn btn-sm btn-primary">新建草稿版本</button>
                </form>
            @endif

            @if ($open && $canSubmit)
                <div style="border-top:1px dashed #eef1f6;margin:12px 0;padding-top:12px">
                    <div class="dv-mini" style="margin-bottom:6px">
                        待处理：<b>{{ $open->version_no }}</b>
                        <span class="dv-badge {{ $open->status }}">{{ $open->statusLabel() }}</span>
                    </div>
                    <form class="dv-form" method="post" action="{{ route('mes.documents.submit', $open) }}">
                        @csrf
                        <div>
                            <label class="form-label">登录密码（电子签名）</label>
                            <input type="password" name="password" class="form-control form-control-sm" placeholder="重新输入登录密码" required>
                            <div class="hint">提交即签名，确认该版本内容完整、可提交审批。</div>
                        </div>
                        <button class="btn btn-sm btn-primary">提交审批并签名</button>
                    </form>
                </div>
            @endif

            @if ($open && $open->status === 'pending' && $canApprove)
                <div style="border-top:1px dashed #eef1f6;margin:12px 0;padding-top:12px">
                    <form class="dv-form" method="post" action="{{ route('mes.documents.approve', $open) }}">
                        @csrf
                        <div>
                            <label class="form-label">签名含义（批准）</label>
                            <input name="meaning" class="form-control form-control-sm" maxlength="200" value="本人已审核该版本内容，批准生效" required>
                        </div>
                        <div class="row2">
                            <div>
                                <label class="form-label">登录密码</label>
                                <input type="password" name="password" class="form-control form-control-sm" required>
                            </div>
                            <div>
                                <label class="form-label">生效日期</label>
                                <input type="date" name="effective_on" class="form-control form-control-sm" value="{{ now()->toDateString() }}">
                            </div>
                        </div>
                        <button class="btn btn-sm btn-primary">批准生效</button>
                    </form>

                    <form class="dv-form" method="post" action="{{ route('mes.documents.reject', $open) }}" style="margin-top:10px">
                        @csrf
                        <div>
                            <label class="form-label">驳回意见</label>
                            <input name="meaning" class="form-control form-control-sm" maxlength="200" placeholder="例如：缺少静电防护要求，请补充后再提交" required>
                        </div>
                        <div class="row2">
                            <div>
                                <label class="form-label">登录密码</label>
                                <input type="password" name="password" class="form-control form-control-sm" required>
                            </div>
                            <div style="display:flex;align-items:flex-end">
                                <button class="btn btn-sm btn-outline-danger w-100">驳回</button>
                            </div>
                        </div>
                    </form>
                </div>
            @endif

            @if ($current)
                <div style="border-top:1px dashed #eef1f6;margin:12px 0;padding-top:12px">
                    @if (! $acknowledged)
                        <form class="dv-form" method="post" action="{{ route('mes.documents.acknowledge', $current) }}">
                            @csrf
                            <div>
                                <label class="form-label">阅读确认（现场签名）</label>
                                <input type="password" name="password" class="form-control form-control-sm" placeholder="登录密码" required>
                                <div class="hint">确认已阅读并理解 {{ $current->version_no }} 的作业要求。</div>
                            </div>
                            <button class="btn btn-sm btn-light">阅读确认签名</button>
                        </form>
                    @else
                        <div class="dv-mini"><i class="fa-solid fa-circle-check" style="color:#237032"></i> 你已对 {{ $current->version_no }} 完成阅读确认。</div>
                    @endif
                </div>
            @endif

            @if ($current && $canApprove)
                <details style="border-top:1px dashed #eef1f6;margin-top:12px;padding-top:10px">
                    <summary class="dv-mini" style="cursor:pointer;color:#b0254d">作废当前生效版本</summary>
                    <form class="dv-form" method="post" action="{{ route('mes.documents.obsolete', $sop) }}" style="margin-top:8px">
                        @csrf
                        <div>
                            <label class="form-label">作废原因</label>
                            <input name="meaning" class="form-control form-control-sm" maxlength="200" placeholder="例如：工艺变更，由新版本替代" required>
                        </div>
                        <div>
                            <label class="form-label">登录密码</label>
                            <input type="password" name="password" class="form-control form-control-sm" required>
                        </div>
                        <button class="btn btn-sm btn-outline-danger">确认作废</button>
                    </form>
                </details>
            @endif

            @if (! $canCreate && ! $canSubmit && ! $canApprove)
                <div class="dv-mini">当前岗位仅可查看与阅读确认；改版由 PE/QE 发起，批准由 QM/生产经理执行，发布由 DCC 执行。</div>
            @endif
        </div>
    </div>

    @if ($current)
        <div class="mes-card">
            <div style="font-weight:600;font-size:14px;margin-bottom:8px">生效版本内容</div>
            <div class="dv-body">{{ $current->content ?: '（该版本未填写正文，以附件为准）' }}</div>
            <div class="dv-mini" style="margin-top:8px">
                文件：{{ $current->file_name ?? '无附件（下载导出正文 txt）' }} ·
                内容指纹：<span class="dv-hash">{{ $current->content_hash ?? '未签名' }}</span>
            </div>
        </div>
    @endif
@endsection
