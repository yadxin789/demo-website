@extends('erp::layouts.admin')

@section('title', 'ECN · ' . $ecn->code)

@section('content')
@php use App\Modules\Erp\Models\Bom\BomEcnRecord; @endphp

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span class="font-monospace">{{ $ecn->code }}</span>
                <span class="badge bg-{{ $ecn->statusBadge() }}">{{ $ecn->statusLabel() }}</span>
            </div>
            <div class="card-body">
                <dl class="row small mb-0">
                    <dt class="col-sm-3 text-muted">所属工程</dt>
                    <dd class="col-sm-9">
                        @if ($ecn->header)
                            <a href="{{ route('erp.bom.projects.show', ['bom' => $ecn->header, 'tab' => 'ecn']) }}" class="text-decoration-none">
                                {{ $ecn->header->bom_code }} · {{ $ecn->header->name }}
                            </a>
                        @else - @endif
                    </dd>
                    <dt class="col-sm-3 text-muted">变更类型</dt><dd class="col-sm-9">{{ $ecn->typeLabel() }}</dd>
                    <dt class="col-sm-3 text-muted">变更内容</dt><dd class="col-sm-9">{{ $ecn->content }}</dd>
                    <dt class="col-sm-3 text-muted">变更原因</dt><dd class="col-sm-9">{{ $ecn->reason ?: '-' }}</dd>
                    <dt class="col-sm-3 text-muted">影响评估</dt><dd class="col-sm-9">{{ $ecn->impact ?: '-' }}</dd>
                    <dt class="col-sm-3 text-muted">旧料处置</dt><dd class="col-sm-9">{{ $ecn->disposal ?: '-' }}</dd>
                    <dt class="col-sm-3 text-muted">生效方式</dt>
                    <dd class="col-sm-9">{{ $ecn->modeLabel() }}{{ $ecn->effective_date ? ' · ' . $ecn->effective_date->format('Y-m-d') : '' }}{{ $ecn->batch_no ? ' · 批次 ' . $ecn->batch_no : '' }}</dd>
                    <dt class="col-sm-3 text-muted">影响/生效版本</dt><dd class="col-sm-9">{{ $ecn->affected_version ?: '-' }}</dd>
                    <dt class="col-sm-3 text-muted">审批</dt>
                    <dd class="col-sm-9">{{ $ecn->approver->name ?? '-' }} {{ $ecn->approval_note ? '· ' . $ecn->approval_note : '' }}</dd>
                    <dt class="col-sm-3 text-muted">申请人 / 时间</dt>
                    <dd class="col-sm-9">{{ $ecn->actor->name ?? '-' }} · {{ $ecn->created_at?->format('Y-m-d H:i') }}</dd>
                </dl>
            </div>
            @if ($transitions !== [])
                <div class="card-footer d-flex gap-2">
                    @can('bom.approve')
                        @foreach ($transitions as $to)
                            <form method="POST" action="{{ route('erp.bom.ecns.transition', $ecn) }}">
                                @csrf
                                <input type="hidden" name="to" value="{{ $to }}">
                                <button class="btn btn-sm {{ $to === BomEcnRecord::REJECTED ? 'btn-outline-danger' : 'btn-primary' }}">
                                    @switch($to)
                                        @case('pending') 提交审批 @break
                                        @case('approved') 批准 @break
                                        @case('rejected') 驳回 @break
                                        @case('effective') 生效并升版 @break
                                    @endswitch
                                </button>
                            </form>
                        @endforeach
                    @else
                        <span class="text-muted small">等待有 BOM 审批权限的岗位处理。</span>
                    @endcan
                </div>
            @endif
        </div>

        @if ($snapshot)
            <div class="card">
                <div class="card-header">生效快照 · {{ $snapshot->version }}</div>
                <div class="card-body small text-muted">
                    校验和 {{ $snapshot->checksum }}<br>
                    条目 {{ count($snapshot->items()) }} 行 · 成本合计 {{ number_format((float) ($snapshot->meta['cost']['total'] ?? 0), 2) }}
                    · 生成于 {{ $snapshot->created_at?->format('Y-m-d H:i') }}
                </div>
            </div>
        @endif
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">流转规则</div>
            <div class="card-body small text-muted">
                <ol class="ps-3 mb-0">
                    <li>草稿 → 待审批：提交后进入审批队列。</li>
                    <li>待审批 → 批准 / 驳回：审批人填写意见。</li>
                    <li>已批准 → 生效：版本号末位 +1，工程回到草稿待重新校验发布，同时生成只读快照。</li>
                    <li>生效后 ECN 不可编辑、不可删除，作为审计留痕。</li>
                </ol>
            </div>
        </div>
    </div>
</div>
@endsection
