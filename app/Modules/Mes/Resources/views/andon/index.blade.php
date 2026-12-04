@extends('mes::layouts.app')

@section('title', '安灯看板 Andon')
@section('sub', '现场异常一键呼叫 · 响应/解决闭环 · 超时升级通知班组长')

@php
    $me = auth('mes')->user();
    $canManage = $me && $me->hasPermissionTo('andon.respond', 'mes');
    $sevClass = ['low' => 'b-draft', 'medium' => 'b-released', 'high' => 'b-progress', 'critical' => 'b-bad'];
    $statusClass = ['open' => 'b-bad', 'acknowledged' => 'b-progress', 'resolved' => 'b-done'];
    $defaultSource = $presetWorkOrder ? 'work_order' : ($presetEquipment ? 'equipment' : 'other');
@endphp

@push('styles')
    <style>
        .andon-wall { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 14px; }
        .andon-card { border-radius: 12px; padding: 14px 16px; background: #fff; border: 1px solid #e6edf6; border-left-width: 5px; box-shadow: 0 2px 8px rgba(22, 35, 63, .05); }
        .andon-card.s-low { border-left-color: #9aa7b6; }
        .andon-card.s-medium { border-left-color: #2f7dd1; }
        .andon-card.s-high { border-left-color: #ff8a2b; }
        .andon-card.s-critical { border-left-color: #e03131; background: #fff8f8; }
        .andon-card.overdue { box-shadow: 0 0 0 2px rgba(224, 49, 49, .35); }
        .andon-card .no { font-family: ui-monospace, Consolas, monospace; font-size: 12px; color: #8a97a8; }
        .andon-card .ttl { font-size: 15px; font-weight: 600; color: #16233f; margin: 4px 0 6px; }
        .andon-card .meta { font-size: 12px; color: #6b7a90; line-height: 1.7; }
        .andon-card .wait { font-size: 22px; font-weight: 700; font-variant-numeric: tabular-nums; color: #16233f; }
        .andon-card .wait small { font-size: 12px; font-weight: 400; color: #8a97a8; margin-left: 4px; }
        .andon-card .wait.bad { color: #e03131; }
        .andon-card .acts { display: flex; gap: 8px; margin-top: 10px; flex-wrap: wrap; }
        .empty-wall { border: 1px dashed #cfd9e6; border-radius: 12px; padding: 34px; text-align: center; color: #8a97a8; }
        .sev-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin-right: 5px; vertical-align: middle; }
    </style>
@endpush

@section('content')
    <div class="mes-kpis">
        <div class="mes-kpi {{ $stat['active'] > 0 ? 'orange' : 'ok' }}">
            <div class="lbl">未闭环呼叫</div>
            <div class="num">{{ $stat['active'] }}</div>
            <div class="hint">待响应 {{ $stat['open'] }} · 处理中 {{ $stat['acknowledged'] }}</div>
        </div>
        <div class="mes-kpi {{ $stat['overdue'] > 0 ? 'bad' : 'ok' }}">
            <div class="lbl">超时未响应</div>
            <div class="num">{{ $stat['overdue'] }}</div>
            <div class="hint">超过 {{ \App\Modules\Mes\Models\AndonCall::OVERDUE_MINUTES }} 分钟 · 建议升级</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">今日呼叫</div>
            <div class="num">{{ $stat['today'] }}</div>
            <div class="hint">今日已解决 {{ $stat['resolved_today'] }}</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">平均响应</div>
            <div class="num">{{ $stat['avg_response'] === null ? '—' : $stat['avg_response'] }}<small>{{ $stat['avg_response'] === null ? '' : '分钟' }}</small></div>
            <div class="hint">从呼叫到有人接单</div>
        </div>
    </div>

    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; margin-bottom:14px; flex-wrap:wrap">
            <div>
                <div style="font-size:15px; font-weight:600; color:#16233f">异常墙</div>
                <div style="font-size:12px; color:#8a97a8">紧急在前、等待久的在前；每 60 秒自动刷新，适合车间大屏</div>
            </div>
            @if ($me)
                <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#andonCallModal">
                    <i class="fa-solid fa-tower-broadcast"></i> 发起异常呼叫
                </button>
            @endif
        </div>

        @if ($active->isEmpty())
            <div class="empty-wall">
                <i class="fa-regular fa-circle-check" style="font-size:26px; color:#227a39"></i>
                <div style="margin-top:8px">当前没有未闭环的异常呼叫，现场状态良好。</div>
            </div>
        @else
            <div class="andon-wall">
                @foreach ($active as $c)
                    <div class="andon-card s-{{ $c->severity }} {{ $c->isOverdue() ? 'overdue' : '' }}">
                        <div style="display:flex; justify-content:space-between; align-items:center">
                            <span class="no">{{ $c->call_no }}</span>
                            <span class="mes-badge {{ $statusClass[$c->status] ?? 'b-draft' }}">{{ $c->statusLabel() }}</span>
                        </div>
                        <div class="ttl">{{ $c->title }}</div>
                        <div class="meta">
                            <span class="mes-badge {{ $sevClass[$c->severity] ?? 'b-draft' }}">{{ $c->severityLabel() }}</span>
                            <span style="margin-left:6px">{{ $c->sourceLabel() }}</span>
                            @if ($c->workCenter)
                                <br>产线：{{ $c->workCenter->code }} {{ $c->workCenter->name }}
                            @endif
                            @if ($c->station)
                                ｜工位：{{ $c->station }}
                            @endif
                            @if ($c->workOrder)
                                <br>工单：{{ $c->workOrder->order_no }}
                            @endif
                            @if ($c->equipment)
                                <br>设备：{{ $c->equipment->code }} {{ $c->equipment->name }}
                            @endif
                            <br>呼叫：{{ $c->caller?->name ?? '—' }} · {{ $c->called_at?->format('H:i') }}
                            @if ($c->responder)
                                ｜响应：{{ $c->responder->name }}
                            @endif
                            @if ($c->escalation_level > 0)
                                <br><span style="color:#e03131">已升级 {{ $c->escalation_level }} 级</span>
                            @endif
                        </div>
                        <div style="margin-top:8px">
                            <span class="wait {{ $c->isOverdue() ? 'bad' : '' }}">{{ $c->waitedMinutes() }}<small>分钟{{ $c->status === 'open' ? '未响应' : '未闭环' }}</small></span>
                        </div>
                        @if ($c->description)
                            <div style="margin-top:6px; font-size:12px; color:#6b7a90; background:#f7f9fc; border-radius:8px; padding:6px 8px">{{ \Illuminate\Support\Str::limit($c->description, 80) }}</div>
                        @endif
                        @if ($canManage)
                            <div class="acts">
                                @if ($c->status === 'open')
                                    <form method="post" action="{{ route('mes.andon.acknowledge', ['call' => $c->id]) }}">
                                        @csrf
                                        <button class="btn btn-sm btn-primary">响应</button>
                                    </form>
                                @endif
                                <button type="button" class="btn btn-sm btn-success btn-resolve"
                                        data-id="{{ $c->id }}" data-no="{{ $c->call_no }}">解决</button>
                                @if ($c->escalation_level < 3)
                                    <form method="post" action="{{ route('mes.andon.escalate', ['call' => $c->id]) }}"
                                          onsubmit="return confirm('确认把 {{ $c->call_no }} 升级并通知班组长？')">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-danger">升级</button>
                                    </form>
                                @endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="mes-card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; margin-bottom:14px; flex-wrap:wrap">
            <form method="get" style="display:flex; gap:8px; flex-wrap:wrap">
                <select name="status" class="form-select form-select-sm" style="width:130px">
                    <option value="">全部状态</option>
                    @foreach (\App\Modules\Mes\Models\AndonCall::STATUSES as $key => $label)
                        <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="source" class="form-select form-select-sm" style="width:140px">
                    <option value="">全部来源</option>
                    @foreach (\App\Modules\Mes\Models\AndonCall::SOURCES as $key => $label)
                        <option value="{{ $key }}" @selected($source === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="btn btn-sm btn-outline-secondary">筛选</button>
                <a href="{{ route('mes.andon.index') }}" class="btn btn-sm btn-link">重置</a>
            </form>
            <div style="font-size:12px; color:#8a97a8">共 {{ $calls->total() }} 条呼叫记录</div>
        </div>

        <table class="mes-table" style="font-size:12px">
            <thead>
            <tr>
                <th>单号</th>
                <th>呼叫时间</th>
                <th>来源</th>
                <th>位置 / 对象</th>
                <th>异常标题</th>
                <th>级别</th>
                <th>状态</th>
                <th>等待</th>
                <th>处理人</th>
                <th>操作</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($calls as $c)
                <tr>
                    <td><span style="font-family:ui-monospace,Consolas,monospace">{{ $c->call_no }}</span></td>
                    <td>{{ $c->called_at?->format('m-d H:i') }}</td>
                    <td>{{ $c->sourceLabel() }}</td>
                    <td>
                        {{ $c->workCenter?->code ?? '—' }}{{ $c->station ? ' / ' . $c->station : '' }}
                        @if ($c->workOrder)<br><span style="color:#8a97a8">{{ $c->workOrder->order_no }}</span>@endif
                        @if ($c->equipment)<br><span style="color:#8a97a8">{{ $c->equipment->code }}</span>@endif
                    </td>
                    <td>{{ \Illuminate\Support\Str::limit($c->title, 36) }}</td>
                    <td><span class="mes-badge {{ $sevClass[$c->severity] ?? 'b-draft' }}">{{ $c->severityLabel() }}</span></td>
                    <td><span class="mes-badge {{ $statusClass[$c->status] ?? 'b-draft' }}">{{ $c->statusLabel() }}</span></td>
                    <td style="font-variant-numeric:tabular-nums; {{ $c->isOverdue() ? 'color:#e03131;font-weight:600' : '' }}">{{ $c->waitedMinutes() }} 分</td>
                    <td>{{ $c->responder?->name ?? '—' }}</td>
                    <td>
                        @if ($canManage && $c->status !== 'resolved')
                            <div style="display:flex; gap:4px; flex-wrap:wrap">
                                @if ($c->status === 'open')
                                    <form method="post" action="{{ route('mes.andon.acknowledge', ['call' => $c->id]) }}">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-primary" style="padding:1px 8px; font-size:12px">响应</button>
                                    </form>
                                @endif
                                <button type="button" class="btn btn-sm btn-outline-success btn-resolve"
                                        style="padding:1px 8px; font-size:12px"
                                        data-id="{{ $c->id }}" data-no="{{ $c->call_no }}">解决</button>
                                @if ($c->escalation_level < 3)
                                    <form method="post" action="{{ route('mes.andon.escalate', ['call' => $c->id]) }}"
                                          onsubmit="return confirm('确认升级 {{ $c->call_no }}？')">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-danger" style="padding:1px 8px; font-size:12px">升级</button>
                                    </form>
                                @endif
                            </div>
                        @else
                            <span style="color:#8a97a8">{{ $c->resolution ? \Illuminate\Support\Str::limit($c->resolution, 20) : '—' }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="10" style="text-align:center; color:#8a97a8; padding:22px">没有符合条件的呼叫记录</td></tr>
            @endforelse
            </tbody>
        </table>

        {{ $calls->links() }}
    </div>

    {{-- 发起呼叫 --}}
    <div class="modal fade" id="andonCallModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <form method="post" action="{{ route('mes.andon.store') }}" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">发起异常呼叫</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="关闭"></button>
                </div>
                <div class="modal-body">
                    @if ($errors->any())
                        <div class="alert alert-danger py-2" style="font-size:13px">{{ $errors->first() }}</div>
                    @endif
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">异常来源</label>
                            <select name="source_type" class="form-select form-select-sm" required>
                                @foreach (\App\Modules\Mes\Models\AndonCall::SOURCES as $key => $label)
                                    <option value="{{ $key }}" @selected(old('source_type', $defaultSource) === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">严重程度</label>
                            <select name="severity" class="form-select form-select-sm" required>
                                @foreach (\App\Modules\Mes\Models\AndonCall::SEVERITIES as $key => $label)
                                    <option value="{{ $key }}" @selected(old('severity', 'medium') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">异常标题</label>
                            <input name="title" value="{{ old('title') }}" class="form-control form-control-sm"
                                   maxlength="120" required placeholder="例如：3 号贴片机抛料率突增">
                        </div>
                        <div class="col-12">
                            <label class="form-label">现象描述</label>
                            <textarea name="description" rows="2" class="form-control form-control-sm" maxlength="2000"
                                      placeholder="什么现象、影响多少产量、已做过什么处置">{{ old('description') }}</textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">产线 / 工作中心</label>
                            <select name="work_center_id" class="form-select form-select-sm">
                                <option value="">不指定</option>
                                @foreach ($centers as $wc)
                                    <option value="{{ $wc->id }}" @selected((int) old('work_center_id') === $wc->id)>{{ $wc->code }} {{ $wc->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">工位</label>
                            <input name="station" value="{{ old('station') }}" class="form-control form-control-sm"
                                   maxlength="64" placeholder="例如：SMT-A-03">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">关联工单</label>
                            <select name="work_order_id" class="form-select form-select-sm">
                                <option value="">不关联</option>
                                @foreach ($workOrders as $wo)
                                    <option value="{{ $wo->id }}" @selected((int) old('work_order_id', $presetWorkOrder) === $wo->id)>{{ $wo->order_no }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">关联设备</label>
                            <select name="equipment_id" class="form-select form-select-sm">
                                <option value="">不关联</option>
                                @foreach ($equipments as $eq)
                                    <option value="{{ $eq->id }}" @selected((int) old('equipment_id', $presetEquipment) === $eq->id)>{{ $eq->code }} {{ $eq->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div style="margin-top:12px; font-size:12px; color:#8a97a8">
                        呼叫后进入「待响应」，{{ \App\Modules\Mes\Models\AndonCall::OVERDUE_MINUTES }} 分钟无响应会标红，可升级通知班组长。
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">取消</button>
                    <button class="btn btn-sm btn-danger">发出呼叫</button>
                </div>
            </form>
        </div>
    </div>

    {{-- 解决 --}}
    <div class="modal fade" id="andonResolveModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="post" action="" id="andonResolveForm" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">解决呼叫 <span id="andonResolveNo" style="font-family:ui-monospace,Consolas,monospace"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="关闭"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label">处理结果</label>
                    <textarea name="resolution" rows="3" class="form-control form-control-sm" maxlength="500" required
                              placeholder="怎么处理的、更换了什么、是否恢复生产"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">取消</button>
                    <button class="btn btn-sm btn-success">确认解决</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            var preset = {{ $presetWorkOrder || $presetEquipment || $errors->any() ? 'true' : 'false' }};
            if (preset) {
                var modal = document.getElementById('andonCallModal');
                if (modal && window.bootstrap) {
                    new bootstrap.Modal(modal).show();
                }
            }

            document.querySelectorAll('.btn-resolve').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var id = btn.dataset.id;
                    var no = btn.dataset.no || '';
                    var form = document.getElementById('andonResolveForm');
                    form.action = '{{ route('mes.andon.resolve', ['call' => '__ID__']) }}'.replace('__ID__', id);
                    document.getElementById('andonResolveNo').textContent = no;
                    new bootstrap.Modal(document.getElementById('andonResolveModal')).show();
                });
            });

            // 看板自动刷新：弹窗打开或页面不可见时跳过
            setInterval(function () {
                if (document.querySelector('.modal.show')) return;
                if (document.visibilityState !== 'visible') return;
                location.reload();
            }, 60000);
        })();
    </script>
@endpush
