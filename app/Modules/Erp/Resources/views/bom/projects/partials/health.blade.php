@php
    $errors = array_values(array_filter($issues, fn ($issue) => $issue['severity'] === 'error'));
    $warnings = array_values(array_filter($issues, fn ($issue) => $issue['severity'] === 'warn'));
@endphp

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header">校验与发布</div>
            <div class="card-body">
                <div class="d-flex gap-2 mb-3">
                    <span class="badge bg-danger-subtle text-danger-emphasis">错误 {{ count($errors) }}</span>
                    <span class="badge bg-warning-subtle text-warning-emphasis">警告 {{ count($warnings) }}</span>
                </div>
                <ul class="list-unstyled small">
                    <li class="mb-2"><i class="fa-solid fa-check text-success me-1"></i>结构完整性与位号唯一性</li>
                    <li class="mb-2"><i class="fa-solid fa-check text-success me-1"></i>阶梯价匹配与 MOQ 告警</li>
                    <li class="mb-2"><i class="fa-solid fa-check text-success me-1"></i>停用物料、缺规格书、替代条件</li>
                    <li class="mb-2"><i class="fa-solid fa-check text-success me-1"></i>发布前校验和必须一致</li>
                </ul>
                <div class="small text-muted">
                    最近校验：{{ $bom->validated_at?->format('Y-m-d H:i') ?? '未校验' }}<br>
                    校验和：{{ $bom->checksum ? substr($bom->checksum, 0, 16) . '…' : '—' }}
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header">问题清单</div>
            <div class="table-responsive" style="max-height: 520px">
                <table class="table table-sm mb-0">
                    <thead class="table-light"><tr><th style="width:70px">级别</th><th style="width:110px">类型</th><th>说明</th><th style="width:70px">行号</th></tr></thead>
                    <tbody>
                        @forelse ($issues as $issue)
                            <tr>
                                <td>
                                    @if ($issue['severity'] === 'error')
                                        <span class="badge bg-danger">错误</span>
                                    @else
                                        <span class="badge bg-warning text-dark">警告</span>
                                    @endif
                                </td>
                                <td class="small">{{ $issue['category'] }}</td>
                                <td class="small">{{ $issue['message'] }}</td>
                                <td class="small text-muted">{{ $issue['line_no'] ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-success py-4"><i class="fa-solid fa-circle-check me-1"></i>没有发现问题。</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
