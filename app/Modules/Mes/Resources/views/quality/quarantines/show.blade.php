@extends('mes::layouts.app')

@section('title', '隔离单 ' . $q->quarantine_no)
@section('sub', $q->statusLabel() . ' · ' . $q->location . ' · 隔离 ' . $q->ageDays() . ' 天')

@section('content')
    @php
        $canReview = auth('mes')->user()?->can('quality.mrb.manage') ?? false;
        $canConclude = auth('mes')->user()?->can('quality.mrb.approve') ?? false;
        $canRelease = auth('mes')->user()?->can('quality.quarantine.release') ?? false;
        $canManage = $canReview || $canConclude || $canRelease;
    @endphp
    @if (session('status'))
        <div class="alert alert-success py-2" style="font-size:13px">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger py-2" style="font-size:13px">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger py-2" style="font-size:13px">{{ $errors->first() }}</div>
    @endif

    <div class="mes-card" style="margin-bottom:14px">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:16px; flex-wrap:wrap">
            <div>
                <div style="font-size:20px; font-weight:700; color:#16233f; font-family:ui-monospace,Consolas,monospace">{{ $q->quarantine_no }}</div>
                <div style="font-size:13px; color:#6b7a90; margin-top:4px">
                    来源 {{ ['defect' => '不良记录', 'inspection' => '检验判定', 'lot' => '批次隔离', 'manual' => '手工'][$q->source_type] ?? $q->source_type }}
                    @if ($q->defect) · 不良 {{ $q->defect->defect_code }} @endif
                    @if ($q->inspection) · 检验单 {{ $q->inspection->inspection_no }} @endif
                </div>
            </div>
            <div style="text-align:right">
                <span class="mes-badge {{ in_array($q->status, ['quarantined', 'scrap'], true) ? 'b-bad' : ($q->status === 'reviewing' ? 'b-progress' : ($q->status === 'released' ? 'b-done' : 'b-released')) }}"
                      style="font-size:13px; padding:6px 12px">{{ $q->statusLabel() }}</span>
                <div style="font-size:12px; color:#8a97a8; margin-top:6px">隔离 {{ $q->quarantined_at?->format('Y-m-d H:i') }}</div>
            </div>
        </div>

        <div class="row g-3" style="margin-top:16px; font-size:13px">
            <div class="col-md-3">
                <div style="color:#8a97a8">数量</div>
                <div style="font-weight:600; color:#c92a2a; font-size:18px">
                    {{ rtrim(rtrim(number_format((float) $q->qty, 3), '0'), '.') }}{{ $q->unit }}
                </div>
            </div>
            <div class="col-md-3">
                <div style="color:#8a97a8">隔离库位</div>
                <div style="font-weight:600">{{ $q->location }}</div>
            </div>
            <div class="col-md-3">
                <div style="color:#8a97a8">工单 / 产品</div>
                <div style="font-weight:600">
                    @if ($q->workOrder)
                        <a href="{{ route('mes.work-orders.show', $q->work_order_id) }}">{{ $q->workOrder->order_no }}</a>
                        <div style="font-size:12px; color:#6b7a90">{{ $q->workOrder->product?->name }}</div>
                    @else — @endif
                </div>
            </div>
            <div class="col-md-3">
                <div style="color:#8a97a8">批次</div>
                <div style="font-family:ui-monospace,Consolas,monospace">
                    @if ($q->lot_no)
                        <a href="{{ route('mes.trace.show', $q->lot_no) }}" style="color:#16233f">{{ $q->lot_no }}</a>
                    @else — @endif
                </div>
            </div>
            <div class="col-md-6">
                <div style="color:#8a97a8">隔离原因</div>
                <div>{{ $q->reason ?: '—' }}</div>
            </div>
            <div class="col-md-6">
                <div style="color:#8a97a8">登记 / 结案</div>
                <div>{{ $q->creator?->name ?? '—' }} · {{ $q->quarantined_at?->format('Y-m-d H:i') }}
                    @if ($q->closed_at) → {{ $q->closed_at->format('Y-m-d H:i') }} @endif</div>
            </div>
            @if ($q->decision)
                <div class="col-md-12">
                    <div style="color:#8a97a8">最终结论</div>
                    <div style="font-weight:600">{{ $conclusions[$q->decision] ?? $q->decision }} · {{ $q->decision_note ?: '—' }}</div>
                </div>
            @endif
        </div>
    </div>

    @if (! $q->isFinal() && $canManage)
        <div class="mes-card" style="margin-bottom:14px">
            <div style="font-weight:600; color:#16233f; margin-bottom:12px">处置动作</div>

            @php
                $draft = $q->reviews->firstWhere('status', 'draft');
            @endphp
            @if ($draft)
                <div style="font-size:13px; color:#6b7a90; margin-bottom:10px">
                    评审 {{ $draft->review_no }} 待结论 · 主持 {{ $draft->chair?->name ?? '未指定' }}
                    @if ($draft->meeting_at) · 会议 {{ $draft->meeting_at->format('m-d H:i') }} @endif
                </div>
                <form method="post" action="{{ route('mes.quality.mrb.conclude', $draft) }}" style="display:flex; gap:8px; flex-wrap:wrap; align-items:flex-end">
                    @csrf
                    @if ($canConclude)
                    <div>
                        <label class="form-label" style="font-size:12px">MRB 结论</label>
                        <select name="conclusion" class="form-select form-select-sm" style="width:150px" required>
                            @foreach ($conclusions as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div style="flex:1; min-width:260px">
                        <label class="form-label" style="font-size:12px">结论说明</label>
                        <input name="note" class="form-control form-control-sm" placeholder="如：返工后全检；让步接收需客户书面同意">
                    </div>
                    <button class="btn btn-sm btn-primary" onclick="return confirm('落定 MRB 结论后，隔离单与不良记录会一并结案，不能再改。')">确认结论</button>
                    @else
                    <div style="font-size:12px; color:#b36b00">MRB 已开，等待质量经理落结论；QE 不能自批。</div>
                    @endif
                </form>
            @else
                <div style="display:flex; gap:16px; flex-wrap:wrap">
                    @if ($canReview)
                    <form method="post" action="{{ route('mes.quality.mrb.store') }}" style="flex:1; min-width:320px; border-right:1px dashed #e3e9f2; padding-right:16px">
                        @csrf
                        <input type="hidden" name="quarantine_id" value="{{ $q->id }}">
                        <div style="font-size:13px; font-weight:600; margin-bottom:8px">开 MRB 评审</div>
                        <div class="row g-2">
                            <div class="col-md-5">
                                <label class="form-label" style="font-size:12px">主持人</label>
                                <select name="chair_id" class="form-select form-select-sm">
                                    <option value="">不限</option>
                                    @foreach ($users as $u)
                                        <option value="{{ $u->id }}">{{ $u->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-7">
                                <label class="form-label" style="font-size:12px">评审成员（可多选）</label>
                                <select name="member_ids[]" class="form-select form-select-sm" multiple size="3">
                                    @foreach ($users as $u)
                                        <option value="{{ $u->id }}">{{ $u->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label" style="font-size:12px">会议时间</label>
                                <input type="datetime-local" name="meeting_at" class="form-control form-control-sm" value="{{ now()->format('Y-m-d\TH:i') }}">
                            </div>
                            <div class="col-md-7">
                                <label class="form-label" style="font-size:12px">评审说明</label>
                                <input name="note" class="form-control form-control-sm" placeholder="如：批次可疑，需工程/质量/生产三方评审">
                            </div>
                        </div>
                        <div style="margin-top:10px">
                            <button class="btn btn-sm btn-primary">开评审</button>
                        </div>
                    </form>
                    @endif

                    @if ($canRelease)
                    <form method="post" action="{{ route('mes.quality.quarantines.release', $q) }}" style="min-width:260px">
                        @csrf
                        <div style="font-size:13px; font-weight:600; margin-bottom:8px">复核合格 · 直接放行</div>
                        <input name="note" class="form-control form-control-sm" placeholder="如：复检合格，误判解除">
                        <div style="margin-top:10px">
                            <button class="btn btn-sm btn-outline-success" onclick="return confirm('确认这批物料复核合格、可以放行？放行后不良记录会结案。')">放行</button>
                        </div>
                    </form>
                    @endif
                </div>
            @endif
        </div>
    @endif

    <div class="mes-card">
        <div style="font-weight:600; color:#16233f; margin-bottom:12px">MRB 评审记录</div>
        <table class="mes-table" style="font-size:13px">
            <thead>
            <tr>
                <th>评审单</th>
                <th>主持人</th>
                <th>成员</th>
                <th>会议时间</th>
                <th>结论</th>
                <th>状态</th>
                <th>结论人 / 时间</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($q->reviews as $r)
                <tr>
                    <td style="font-family:ui-monospace,Consolas,monospace">{{ $r->review_no }}</td>
                    <td>{{ $r->chair?->name ?? '—' }}</td>
                    <td style="font-size:12px; color:#6b7a90">{{ implode('、', $r->memberNames()) ?: '—' }}</td>
                    <td>{{ $r->meeting_at?->format('Y-m-d H:i') ?? '—' }}</td>
                    <td>
                        @if ($r->conclusion)
                            <span class="mes-badge {{ $r->conclusion === 'scrap' ? 'b-bad' : ($r->conclusion === 'rework' ? 'b-progress' : 'b-released') }}">
                                {{ $conclusions[$r->conclusion] ?? $r->conclusion }}
                            </span>
                        @else — @endif
                    </td>
                    <td>
                        <span class="mes-badge {{ $r->status === 'concluded' ? 'b-done' : 'b-draft' }}">
                            {{ $r->status === 'concluded' ? '已结论' : '待评审' }}
                        </span>
                    </td>
                    <td style="font-size:12px; color:#6b7a90">
                        {{ $r->decider?->name ?? '—' }}
                        @if ($r->decided_at) · {{ $r->decided_at->format('m-d H:i') }} @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><div class="mes-empty">还没有评审记录。点上方「开评审」召集 MRB。</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection

