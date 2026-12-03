# MES 系统集成接口 v1

> 版本：2026-12-03（P1-08）
> 适用：`demo-website` 的 MES 产品，接口前缀 `/api/mes/v1`
> 入口：后台「系统 → 系统集成接口」(`/mes/admin/integrations`)，仅 `admin` 角色可管理

---

## 1. 定位

MES 本身不承担 ERP 的主数据职责。本接口用于让 ERP、WMS、IoT 网关与外部系统在不直接读写 MES 数据库的前提下完成：

| 方向 | 内容 | 方式 |
| --- | --- | --- |
| ERP → MES | 工单下达/变更、物料主数据、库存数量 | REST 写接口 |
| MES → ERP | 工单下达、报工、发料、检验提交、设备报修、接班确认 | Webhook |
| IoT/PLC → MES | 设备温度、转速、计数、电流等遥测 | REST 批量写接口 |
| 外部查询 | 工单、物料、设备台账、单台设备遥测 | REST 只读接口 |

设计边界：

- 所有写接口按业务键 upsert，不要求外部系统先查 ID。
- Token 只保存 SHA-256 摘要，明文仅在创建时返回一次。
- Webhook 同步投递，单次 4 秒超时；失败只记录投递日志，不回滚业务动作。
- 遥测只落 `equipment_telemetry`，不自动触发停机、报修或改变设备状态。

---

## 2. 认证

请求头：

```http
Authorization: Bearer mes_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
Accept: application/json
```

Token 在后台创建，权限域（abilities）三选或多选：

| 权限域 | 允许的接口 |
| --- | --- |
| `read` | health、工单/物料/设备查询、设备遥测查询 |
| `write` | 工单 upsert、物料 upsert、库存同步 |
| `iot` | `POST /iot/telemetry` |
| `*` | 全部（预留） |

失败响应：

| HTTP | code | 含义 |
| --- | --- | --- |
| 401 | `missing_token` / `invalid_token` | 未带 Token、Token 无效或已撤销 |
| 401 | `token_expired` | Token 超过有效期 |
| 403 | `ability_denied` | 权限域不足（如只有 read 调 write 接口） |
| 429 | — | 超过 120 次/分钟限流 |

统一错误体：

```json
{
  "ok": false,
  "error": { "code": "ability_denied", "message": "该 Token 没有 write 权限。" }
}
```

成功体：

```json
{ "ok": true, "data": { } }
```

---

## 3. 幂等

三个写接口均支持：

- 请求头 `Idempotency-Key`（推荐）；
- 或请求体 `external_ref` 作为兜底 key。

规则：

1. 同一个 key 重复提交且请求体完全一致 → 返回首次的状态码与响应，并带 `X-MES-Idempotent-Replay: true`。
2. 同一个 key 提交不同请求体 → `409 idempotency_conflict`。
3. 未提供 key → 按普通请求处理，不做去重。
4. 仅成功响应（HTTP < 400）会记录幂等键；失败可修正后重试。

---

## 4. 接口

### 4.1 健康检查

`GET /api/mes/v1/health` · `read`

```json
{
  "ok": true,
  "data": {
    "service": "mes-integration",
    "version": "v1",
    "time": "2026-12-03T06:20:00+00:00",
    "materials": 128,
    "work_orders": 36,
    "telemetry": 240
  }
}
```

### 4.2 工单查询

`GET /api/mes/v1/work-orders` · `read`

查询参数：`status`（`draft/released/in_progress/done/closed`）、`updated_since`（ISO 时间）、`limit`（1–100，默认 50）。

返回按 `updated_at` 倒序的工单数组，字段：

`id`、`order_no`、`status`、`product_code`、`plan_qty`、`done_qty`、`defect_qty`、`plan_start`、`plan_end`、`priority`、`source`、`external_ref`、`updated_at`。

### 4.3 工单同步（ERP → MES）

`POST /api/mes/v1/work-orders` · `write`

```json
{
  "order_no": "ERP-WO-20261203-001",
  "product_code": "MJ-FG-001",
  "plan_qty": 120,
  "bom_code": "BOM-MJ-FG-001",
  "routing_code": "RT-MJ-FG-001",
  "factory_code": "F01",
  "plan_start": "2026-12-04",
  "plan_end": "2026-12-10",
  "priority": 3,
  "customer": "华南渠道",
  "remark": "ERP 同步",
  "external_ref": "ERP-SO-88231"
}
```

必填：`order_no`、`product_code`、`plan_qty`。`product_code` 必须是 MES 已有物料编码。

upsert 规则：

- 新工单：状态 `draft`，`source=erp`，`external_ref` 写入。
- 已存在且状态 `draft`、`done_qty=0`：可更新计划量、BOM、工艺。
- 其他状态：只更新工厂、计划日期、优先级、客户、备注，避免 ERP 覆盖 MES 现场进度。
- `plan_start/plan_end` 缺省：今天 / 今天 +7 天。
- 返回 `201`（新建）或 `200`（更新）：

```json
{
  "ok": true,
  "data": {
    "work_order": { "order_no": "ERP-WO-20261203-001", "status": "draft", "source": "erp", "...": "..." },
    "created": true
  }
}
```

### 4.4 物料查询 / 同步

`GET /api/mes/v1/materials` · `read`

参数：`category`（`raw/semi/finished`）、`keyword`（编码或名称模糊）、`limit`。

`POST /api/mes/v1/materials` · `write`

```json
{
  "code": "ERP-RM-0099",
  "name": "铝合金外壳",
  "spec": "120×80×25mm",
  "unit": "件",
  "category": "raw",
  "safety_stock": 200,
  "stock_qty": 860,
  "std_cost": 12.5,
  "is_active": true,
  "remark": "ERP 新增"
}
```

`code` 只允许大写字母、数字、`_`、`-`，2–40 位；`category` 必填三选一。按 `code` upsert，返回 `created` 标志。

### 4.5 库存同步

`POST /api/mes/v1/inventory` · `write`

```json
{ "material_code": "MJ-FG-001", "mode": "adjust", "qty": -5 }
```

| mode | 语义 | 约束 |
| --- | --- | --- |
| `set` | 直接设为目标数量 | `qty >= 0` |
| `adjust` | 在当前数量上增减 | 正数入库、负数出库 |

返回：

```json
{
  "ok": true,
  "data": { "material_code": "MJ-FG-001", "mode": "adjust", "before": 45, "change": -5, "after": 40 }
}
```

> 该接口只改 `materials.stock_qty`，不生成出入库流水；需要流水时走 MES 领料/入库业务单据。

### 4.6 设备台账

`GET /api/mes/v1/equipment` · `read`

参数：`status`、`limit`。返回 `code`、`name`、`status`、`work_center`、`last_check_at`、`updated_at`。

### 4.7 IoT 遥测上报

`POST /api/mes/v1/iot/telemetry` · `iot`

单条：

```json
{
  "equipment_code": "EQ-CNC-001",
  "metric": "spindle_speed",
  "value": 4200,
  "unit": "rpm",
  "recorded_at": "2026-12-03T06:18:00+00:00",
  "source": "plc-gateway",
  "external_ref": "gw-001-20261203-141800",
  "payload": { "axis": "main" }
}
```

批量：`{"items":[...]}`，1–100 条，字段同上。

规则：

- `equipment_code` 必须存在，否则整批返回 `422 unknown_equipment`，不落任何一条。
- `external_ref` 已存在则计入 `duplicated`，不重复落库。
- `source` 缺省 `iot`。
- 返回 `201`：

```json
{ "ok": true, "data": { "accepted": 3, "duplicated": 1 } }
```

### 4.8 单台设备遥测查询

`GET /api/mes/v1/equipment/{code}/telemetry` · `read`

参数：`metric`、`since`（ISO 时间）、`limit`。按采集时间倒序返回 `metric`、`value`、`unit`、`recorded_at`、`source`、`payload`。

---

## 5. Webhook

后台创建订阅，事件从下列固定集合选择：

| 事件 | 触发点 |
| --- | --- |
| `work_order.released` | 工单下达 |
| `production.reported` | 报工提交 |
| `material.issued` | 生产领料 |
| `inspection.submitted` | 检验单提交 |
| `equipment.repair_requested` | 设备报修 |
| `shift.confirmed` | 接班确认 |
| `webhook.test` | 后台「测试」按钮，不开放订阅 |

请求头：

```http
X-MES-Event: work_order.released
X-MES-Delivery: 18
X-MES-Signature: sha256=<hex>
Content-Type: application/json
```

签名算法：

```php
$rawBody = file_get_contents('php://input');
$expected = 'sha256=' . hash_hmac('sha256', $rawBody, $secret);
hash_equals($expected, $_SERVER['HTTP_X_MES_SIGNATURE']);
```

请求体：

```json
{
  "event": "work_order.released",
  "occurred_at": "2026-12-03T06:22:10+00:00",
  "source": "mes",
  "data": {
    "action": "work_order_release",
    "summary": "工单下达：WO-20261203-001",
    "context": { "work_order_id": 12, "plan_qty": 120 },
    "actor_id": 2
  }
}
```

`occurred_at` 使用应用时区（当前配置为 UTC），对接方按 ISO 8601 解析即可。

投递规则：

- 同步 POST，连接 + 读取总超时 4 秒。
- HTTP 2xx 记为 `success`，其余或网络异常记为 `failed`，错误写入投递日志。
- 失败不重试、不影响原业务事务；后台可查看最近投递并手动测试。
- 密钥使用 Laravel `encrypted` cast 存储，需保证 `APP_KEY` 不变；更换 `APP_KEY` 会导致旧密钥无法解密。
- 演示接收端：`POST /api/mes/v1/webhook-sink`（免鉴权，只回显事件、投递号、签名与请求体哈希）。

---

## 6. PLC / IoT 接入预留

当前版本采用「网关轮询/边沿上报 → HTTP JSON」的最小闭环，不直接接 PLC 协议。现场落地建议：

1. PLC（Modbus TCP / OPC UA / S7）→ 边缘网关（Node-RED、ThingsBoard Gateway 或厂商网关）。
2. 网关按设备编码映射 MES `equipments.code`，每 5–60 秒批量 POST `/iot/telemetry`。
3. 网关本地缓存失败请求，恢复后按 `external_ref` 重放，MES 侧自动去重。
4. 需要反向控制（如停机、下发参数）时，另建「控制指令」接口与安全确认流程，不复用遥测接口。

---

## 7. 联调示例

```bash
BASE=http://127.0.0.1:8010/api/mes/v1
TOKEN=mes_xxx

curl -s $BASE/health -H "Authorization: Bearer $TOKEN" -H "Accept: application/json"

curl -s -X POST $BASE/work-orders \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: erp-wo-20261203-001" \
  -d '{"order_no":"ERP-WO-20261203-001","product_code":"MJ-FG-001","plan_qty":120}'

curl -s -X POST $BASE/iot/telemetry \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"equipment_code":"EQ-CNC-001","metric":"spindle_speed","value":4200,"unit":"rpm","external_ref":"gw-001-141800"}'
```

服务器环境把 `BASE` 换成 `http://127.0.0.1/api/mes/v1`（同机）或 `https://yad-erp.com/api/mes/v1`（外网）。

---

## 8. 数据表

| 表 | 用途 |
| --- | --- |
| `integration_api_tokens` | Token 摘要、权限域、有效期、最近调用 |
| `integration_requests` | 幂等键、请求哈希、首次响应 |
| `integration_webhooks` | 订阅地址、加密密钥、事件、启停、失败计数 |
| `integration_webhook_deliveries` | 每次投递的事件、请求体、响应码、错误 |
| `equipment_telemetry` | 设备遥测值、单位、采集时间、来源、原始 payload |

`work_orders` 增加 `source`（`mes/erp`）与 `external_ref`（唯一，可空），用于区分来源与外部单据号。
