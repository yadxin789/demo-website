@extends('mes::layouts.app')

@section('title', '后台 · 系统集成接口')
@section('sub', '对外 REST API Token、Webhook 订阅、投递日志与 IoT 设备遥测；仅系统管理员可管理')

@section('content')
    @if ($issuedToken)
        <div class="alert alert-warning">
            <div class="fw-semibold mb-1">Token「{{ $issuedTokenName }}」只显示这一次</div>
            <div class="small mb-2">请立即复制到 ERP / IoT 网关的密钥配置中；关闭页面后无法再次查看明文。</div>
            <input class="form-control" readonly value="{{ $issuedToken }}" onclick="this.select()">
        </div>
    @endif

    @if ($issuedWebhookSecret)
        <div class="alert alert-warning">
            <div class="fw-semibold mb-1">Webhook 签名密钥只显示这一次</div>
            <div class="small mb-2">接收端用该密钥对原始请求体做 HMAC-SHA256，校验 <code>X-MES-Signature</code>。</div>
            <input class="form-control" readonly value="{{ $issuedWebhookSecret }}" onclick="this.select()">
        </div>
    @endif

    <div class="mes-kpis">
        <div class="mes-kpi">
            <div class="lbl">启用 Token</div>
            <div class="num">{{ $stats['active_tokens'] }}</div>
            <div class="hint">共 {{ $tokens->count() }} 个最近创建</div>
        </div>
        <div class="mes-kpi ok">
            <div class="lbl">启用 Webhook</div>
            <div class="num">{{ $stats['active_webhooks'] }}</div>
            <div class="hint">共 {{ $webhooks->count() }} 个订阅</div>
        </div>
        <div class="mes-kpi orange">
            <div class="lbl">24h 投递</div>
            <div class="num">{{ $stats['success24'] }}<small>成功</small></div>
            <div class="hint">失败 {{ $stats['failed24'] }} 次</div>
        </div>
        <div class="mes-kpi">
            <div class="lbl">24h IoT 遥测</div>
            <div class="num">{{ $stats['telemetry24'] }}</div>
            <div class="hint">{{ $stats['telemetry_devices'] }} 台设备</div>
        </div>
    </div>

    <div class="mes-card">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <div class="fw-semibold">API Token</div>
                <div class="text-muted small">ERP / IoT 网关用 Bearer Token 调用；权限域分 read / write / iot。</div>
            </div>
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('mes.system.users.index') }}">返回后台</a>
        </div>

        <form method="post" action="{{ route('mes.admin.integrations.tokens.store') }}" class="row g-2 align-items-end mb-3">
            @csrf
            <div class="col-md-3">
                <label class="form-label small">Token 名称</label>
                <input name="name" class="form-control form-control-sm" placeholder="ERP 生产库" required>
            </div>
            <div class="col-md-4">
                <label class="form-label small">权限域</label>
                <div class="d-flex gap-3 small">
                    <label><input type="checkbox" name="abilities[]" value="read" checked> 只读</label>
                    <label><input type="checkbox" name="abilities[]" value="write" checked> 写入</label>
                    <label><input type="checkbox" name="abilities[]" value="iot"> IoT</label>
                </div>
            </div>
            <div class="col-md-2">
                <label class="form-label small">有效期（可空）</label>
                <input type="date" name="expires_at" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <button class="btn btn-sm btn-primary w-100">创建 Token</button>
            </div>
        </form>

        <table class="mes-table table align-middle mb-0">
            <thead>
            <tr>
                <th>名称</th>
                <th>前缀</th>
                <th>权限</th>
                <th>状态</th>
                <th>最近调用</th>
                <th>有效期</th>
                <th>操作</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($tokens as $token)
                <tr>
                    <td><b>{{ $token->name }}</b></td>
                    <td><span class="text-muted small">{{ $token->prefix }}…</span></td>
                    <td>
                        @foreach ($token->abilities as $ability)
                            <span class="badge text-bg-light">{{ $ability }}</span>
                        @endforeach
                    </td>
                    <td>
                        <span class="badge {{ $token->active ? 'text-bg-success' : 'text-bg-secondary' }}">
                            {{ $token->active ? '启用' : '已撤销' }}
                        </span>
                    </td>
                    <td class="small">{{ $token->last_used_at?->format('Y-m-d H:i:s') ?? '—' }}</td>
                    <td class="small">{{ $token->expires_at?->format('Y-m-d') ?? '长期' }}</td>
                    <td>
                        @if ($token->active)
                            <form method="post" action="{{ route('mes.admin.integrations.tokens.revoke', $token) }}"
                                  onsubmit="return confirm('撤销后该 Token 立即失效，确定继续？')">
                                @csrf
                                <button class="btn btn-sm btn-outline-danger">撤销</button>
                            </form>
                        @else
                            <span class="text-muted small">—</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-muted">暂无 Token；创建后把明文交给对接方，数据库只保存摘要。</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="mes-card">
        <div class="fw-semibold mb-1">Webhook 订阅</div>
        <div class="text-muted small mb-3">业务审计触发对应事件后，同步 POST 到回调地址；失败不影响业务动作。</div>

        <form method="post" action="{{ route('mes.admin.integrations.webhooks.store') }}" class="row g-2 mb-3">
            @csrf
            <div class="col-md-3">
                <label class="form-label small">订阅名称</label>
                <input name="name" class="form-control form-control-sm" placeholder="ERP 事件接收" required>
            </div>
            <div class="col-md-5">
                <label class="form-label small">回调地址</label>
                <input name="url" class="form-control form-control-sm" placeholder="https://erp.example.com/webhooks/mes" required>
            </div>
            <div class="col-md-2">
                <label class="form-label small">签名密钥（可空）</label>
                <input name="secret" class="form-control form-control-sm" placeholder="留空自动生成">
            </div>
            <div class="col-md-2">
                <label class="form-label small">状态</label>
                <label class="form-check small"><input class="form-check-input" type="checkbox" name="active" value="1" checked> 启用</label>
            </div>
            <div class="col-md-9">
                <label class="form-label small">订阅事件</label>
                <div class="d-flex flex-wrap gap-3 small">
                    @foreach ($events as $key => $label)
                        <label><input type="checkbox" name="events[]" value="{{ $key }}"> {{ $label }}</label>
                    @endforeach
                </div>
            </div>
            <div class="col-md-3">
                <label class="form-label small">说明</label>
                <input name="description" class="form-control form-control-sm" placeholder="可选">
            </div>
            <div class="col-12">
                <button class="btn btn-sm btn-primary">保存 Webhook</button>
            </div>
        </form>

        <table class="mes-table table align-middle mb-0">
            <thead>
            <tr>
                <th>名称 / 地址</th>
                <th>事件</th>
                <th>最近投递</th>
                <th>状态</th>
                <th>操作</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($webhooks as $webhook)
                <tr>
                    <td>
                        <b>{{ $webhook->name }}</b>
                        <div class="small text-muted text-break">{{ $webhook->url }}</div>
                    </td>
                    <td>
                        @foreach ($webhook->events as $event)
                            <span class="badge text-bg-light">{{ $events[$event] ?? $event }}</span>
                        @endforeach
                    </td>
                    <td class="small">
                        {{ $webhook->last_sent_at?->format('Y-m-d H:i:s') ?? '—' }}
                        @if ($webhook->last_status)
                            <div class="text-muted">{{ $webhook->last_status }} · 失败累计 {{ $webhook->failure_count }}</div>
                        @endif
                    </td>
                    <td>
                        <span class="badge {{ $webhook->active ? 'text-bg-success' : 'text-bg-secondary' }}">
                            {{ $webhook->active ? '启用' : '停用' }}
                        </span>
                    </td>
                    <td>
                        <div class="d-flex gap-1">
                            <form method="post" action="{{ route('mes.admin.integrations.webhooks.test', $webhook) }}">
                                @csrf
                                <button class="btn btn-sm btn-outline-primary">测试</button>
                            </form>
                            <form method="post" action="{{ route('mes.admin.integrations.webhooks.toggle', $webhook) }}">
                                @csrf
                                <button class="btn btn-sm btn-outline-secondary">{{ $webhook->active ? '停用' : '启用' }}</button>
                            </form>
                            <form method="post" action="{{ route('mes.admin.integrations.webhooks.delete', $webhook) }}"
                                  onsubmit="return confirm('删除订阅后不再投递，确定继续？')">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger">删除</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">暂无 Webhook；可先建一个指向测试接收端的订阅验证签名。</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="mes-card">
        <div class="fw-semibold mb-3">最近 Webhook 投递</div>
        <table class="mes-table table mb-0">
            <thead>
            <tr>
                <th>时间</th>
                <th>订阅</th>
                <th>事件</th>
                <th>结果</th>
                <th>响应 / 错误</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($deliveries as $delivery)
                <tr>
                    <td class="small">{{ $delivery->created_at?->format('Y-m-d H:i:s') }}</td>
                    <td>{{ $delivery->webhook?->name ?? '已删除订阅' }}</td>
                    <td><span class="badge text-bg-light">{{ $events[$delivery->event] ?? $delivery->event }}</span></td>
                    <td>
                        <span class="badge {{ $delivery->status === 'success' ? 'text-bg-success' : 'text-bg-danger' }}">
                            {{ $delivery->status }}
                        </span>
                        <span class="small text-muted">{{ $delivery->response_code ? 'HTTP '.$delivery->response_code : '' }}</span>
                    </td>
                    <td class="small text-muted text-break">{{ $delivery->error ?: mb_substr((string) $delivery->response_body, 0, 120) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">暂无投递；点 Webhook 行的「测试」会生成一条。</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="mes-card">
        <div class="fw-semibold mb-1">IoT / PLC 遥测</div>
        <div class="text-muted small mb-3">网关通过 <code>POST /api/mes/v1/iot/telemetry</code> 上报；只做采集与展示，不自动改设备状态。</div>
        <table class="mes-table table mb-0">
            <thead>
            <tr>
                <th>采集时间</th>
                <th>设备</th>
                <th>指标</th>
                <th>值</th>
                <th>来源</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($telemetry as $row)
                <tr>
                    <td class="small">{{ $row->recorded_at?->format('Y-m-d H:i:s') }}</td>
                    <td>{{ $row->equipment_code }}</td>
                    <td>{{ $row->metric }}</td>
                    <td><b>{{ rtrim(rtrim(number_format((float) $row->value, 4), '0'), '.') }}</b> {{ $row->unit }}</td>
                    <td class="small text-muted">{{ $row->source }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">暂无遥测；用 IoT Token 上报一条后即可看到。</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="mes-card">
        <div class="fw-semibold mb-3">接口清单（API v1）</div>
        <table class="mes-table table mb-3">
            <thead><tr><th>方法</th><th>路径</th><th>权限域</th><th>用途</th></tr></thead>
            <tbody>
            <tr><td>GET</td><td>/api/mes/v1/health</td><td>read</td><td>连通性与数据量检查</td></tr>
            <tr><td>GET</td><td>/api/mes/v1/work-orders</td><td>read</td><td>工单查询（status / updated_since / limit）</td></tr>
            <tr><td>POST</td><td>/api/mes/v1/work-orders</td><td>write</td><td>ERP 工单同步（按 order_no upsert）</td></tr>
            <tr><td>GET</td><td>/api/mes/v1/materials</td><td>read</td><td>物料查询（category / keyword / limit）</td></tr>
            <tr><td>POST</td><td>/api/mes/v1/materials</td><td>write</td><td>物料主数据同步（按 code upsert）</td></tr>
            <tr><td>POST</td><td>/api/mes/v1/inventory</td><td>write</td><td>库存同步（set / adjust）</td></tr>
            <tr><td>GET</td><td>/api/mes/v1/equipment</td><td>read</td><td>设备台账查询</td></tr>
            <tr><td>POST</td><td>/api/mes/v1/iot/telemetry</td><td>iot</td><td>单条或最多 100 条 IoT 遥测上报</td></tr>
            <tr><td>GET</td><td>/api/mes/v1/equipment/{code}/telemetry</td><td>read</td><td>按设备查询遥测</td></tr>
            <tr><td>POST</td><td>/api/mes/v1/webhook-sink</td><td>免鉴权</td><td>演示用 Webhook 接收端</td></tr>
            </tbody>
        </table>

        <div class="small text-muted mb-1">写接口统一支持请求头 <code>Idempotency-Key</code>；重复提交同一 key 返回首次响应，并带 <code>X-MES-Idempotent-Replay: true</code>。</div>
        <pre class="small bg-light p-3 rounded mb-0">curl -X POST http://127.0.0.1:8010/api/mes/v1/inventory \
  -H "Authorization: Bearer mes_xxx" \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: erp-inv-20261203-001" \
  -d "{\"material_code\":\"MJ-FG-001\",\"mode\":\"adjust\",\"qty\":-5}"</pre>
    </div>
@endsection
