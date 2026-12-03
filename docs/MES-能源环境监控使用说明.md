# MES 能源与环境监控使用说明（P2-01）

## 1. 入口与定位

登录 MES 后，左侧「质量与设备」组下进入「能源与环境」，地址 `http://<站点>/mes/energy`。

这是车间级的水、电、气、压缩空气与温湿度/洁净度总览，用来回答四个问题：

1. 今天用了多少电、花了多少能源成本；
2. 每做一件合格品，摊多少电；
3. 哪块表本月快超配额、哪块已经超了；
4. 哪个车间温湿度或粒子数超阈值，是否需要开空调、除湿或检查过滤网。

它不直接控制设备、不自动停机、不改工单状态；只做采集、汇总、阈值提示。

## 2. 页面组成

- 顶部：当前组织视角、表计在线数、环境点位在线数。
- 四个 KPI：今日电耗、今日能耗成本、单位电耗、近 24 小时环境异常。
- 四类能源汇总：电力、自来水、天然气、压缩空气的近 N 日消费与成本。
- 近 N 日成本柱状趋势：支持 `7 / 14 / 30` 天切换。
- 能耗表计表：最新累计、今日、近 N 日、本月/配额、单价、状态。
- 车间环境点位卡：最新温度/湿度/粒子数、各点位阈值、近 24 小时范围与异常次数。
- 手工补录：能耗读数、环境读数两个表单；只有 `energy.manage` 权限可见。

移动端 390px 下，表计表自动转为逐行卡片，页面无横向溢出；KPI 为 2×2。

## 3. 能耗口径

### 3.1 表计与读数

- 表计类型：`electricity` 电力、`water` 自来水、`gas` 天然气、`compressed_air` 压缩空气。
- `reading_value` 是表计**累计读数**，不是本次用量。
- `consumption` 是区间消费：本次累计读数 − 同表上一条累计读数，最小为 0（换表/回零不会产生负数）。
- 插入历史读数后，系统会重算该表后续读数的区间消费，保证累计链连续。

### 3.2 今日、近 N 日、本月

- 今日：应用时区当天 00:00 起的 `consumption` 合计。
- 近 N 日：从 N−1 天前 00:00 到当前时刻的 `consumption` 合计。
- 本月：自然月 1 日 00:00 起的 `consumption` 合计；与 `monthly_quota` 比较。
- 本月配额使用率：`本月消费 / 月配额 × 100%`；≥90% 显示「接近配额」，≥100% 显示「超配额」。

> 应用时区当前是 UTC。手工表单里的读数时间按 UTC 解释；如果现场按北京时间录入，需要先减 8 小时，或由 IoT 网关注入带时区的 ISO 时间。

### 3.3 单位电耗

\[
\text{单位电耗} = \frac{\text{窗口内电力消费}}{\text{同窗口 ProductionReport.ok\_qty 合计}}
\]

- 只算电力，不把水/气/压缩空气折进分子。
- 分母是报工的合格数，不是计划数、不是入库数。
- 产出为 0 时返回空值，页面显示「—」。
- 有组织视角时，分子按表计所属工作中心过滤，分母按报工工序工作中心过滤。

## 4. 环境阈值

每个传感器独立配置：

- 温度上下限 `temp_min / temp_max`；
- 湿度上下限 `humidity_min / humidity_max`；
- 粒子数上限 `particle_limit`，没有洁净度要求的点位可留空。

判定规则：

- **报警 `alarm`**：温度超上限 +2℃ 或低于下限 −2℃；湿度超上限 +10% 或低于下限 −10%；粒子数超上限 1.2 倍。
- **预警 `warning`**：温度/湿度只要越界但未到报警幅度；粒子数超上限但未到 1.2 倍。
- **正常 `normal`**：全部在阈值内。

状态在写入时判定并落库，页面展示最新一条读数的状态；改阈值不会回改历史状态。

## 5. 手工补录

适用于网关断线、换表、校验、临时点位。

### 能耗

1. 选择能耗表；
2. 填累计读数（不是本次用量）；
3. 填读数时间；
4. 备注写原因，例如「换表」「网关断线补录」。

保存后提示本次区间消费。若累计读数低于上一条，区间消费记 0，不会出现负数。

### 环境

1. 选择点位；
2. 温度、湿度必填；粒子数按点位是否采集洁净度选填；
3. 填读数时间。

保存后提示判定结果（正常/预警/报警）。

## 6. IoT / ERP 接入

开放 API 需要 `Authorization: Bearer <Token>`，Token 在「系统管理 → 系统集成」创建，能力需包含 `iot`。演示 Token 明文仅用于演示：

```text
mes_demo_erp_gateway_20261203_readwrite_iot
```

### 6.1 读取表计

```bash
curl -H "Authorization: Bearer $TOKEN" \
  http://<站点>/api/mes/v1/energy
```

返回每块表的编码、类型、单位、工作中心、单价、月配额、本月消费、最新累计读数。

### 6.2 读取环境点位

```bash
curl -H "Authorization: Bearer $TOKEN" \
  http://<站点>/api/mes/v1/environment
```

### 6.3 写入能耗读数（单条）

```bash
curl -X POST http://<站点>/api/mes/v1/energy/readings \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "meter_code": "EM-SMT-01",
    "reading_value": 4123.5,
    "reading_at": "2026-12-03T09:00:00+08:00",
    "external_ref": "gw-smt-20261203-0900",
    "note": "网关整点采集"
  }'
```

- 新增返回 `201`，`data.accepted=1`；
- 同 `external_ref` 重放返回 `200`，`data.duplicated=1`；
- 业务错误返回 `422`，`data.errors` 给首条原因。

### 6.4 批量写入（最多 100 条）

```json
{
  "items": [
    {"meter_code": "EM-SMT-01", "reading_value": 4123.5, "external_ref": "gw-smt-001"},
    {"meter_code": "EM-ASM-01", "reading_value": 2890.0, "external_ref": "gw-asm-001"}
  ]
}
```

批量里只要有一个表计不存在/停用，整批返回 422，不落半批。

### 6.5 写入环境读数

```bash
curl -X POST http://<站点>/api/mes/v1/environment/readings \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "sensor_code": "ENV-SMT-01",
    "temperature": 24.2,
    "humidity": 52.5,
    "particle_count": 310000,
    "external_ref": "gw-env-smt-20261203-0900"
  }'
```

温度范围 −40–80℃，湿度 0–100%，粒子数 0–1,000,000,000。

## 7. 权限

| 权限 | 作用 | 角色 |
| --- | --- | --- |
| `energy.view` | 查看能源与环境总览 | 计划员、班组长、设备工程师、管理员 |
| `energy.manage` | 手工补录能耗/环境读数 | 设备工程师、管理员 |

检验员没有 `energy.view`，访问 `/mes/energy` 会被退回工作台并提示「该页面不属于您的岗位」。

## 8. 演示数据

演示种子 `C:\Temp\mes-energy-seed.php` 可重复执行：

```bash
php C:\Temp\mes-energy-seed.php E:/demo-website/database/mes.sqlite
```

写入：

- 6 块表：SMT/THT/装配电力、装配自来水、回流焊天然气、SMT 压缩空气；
- 3 个环境点位：SMT 贴片车间（带粒子数）、插件焊接区、整机装配车间；
- 近 7 天每 4 小时一条读数；
- 装配电力月配额 1,000 kWh，演示月消费约 1,050 → 超配额；
- 装配自来水月配额 38 m³，演示月消费约 35 → 接近配额；
- SMT 点位最后一个槽位温度 28.4℃、粒子 440,000 → 报警；前一个槽位 26.8℃、粒子 387,200 → 预警；装配点位最后湿度 73% → 预警。

种子按 `external_ref` 幂等，重复执行只补新增时段，不会重复插入。

## 9. 推荐演示路径

1. 用 `admin` 登录，打开「能源与环境」；
2. 指出今日电耗、今日成本、单位电耗 2.49 kWh/件、环境异常 3 条；
3. 看柱状趋势，切 30 天，说明按日汇总；
4. 在表计表指出装配电力「超配额」、装配水表「接近配额」；
5. 在环境卡指出 SMT「报警」、装配「预警」，说明阈值分级；
6. 切组织视角到「深圳一厂」，惠州装配表计消失，说明按工作中心过滤；
7. 用 `eq` 登录，手工补录一条能耗/环境读数，展示区间消费自动计算；
8. 用 `qc` 登录访问，展示岗位权限拦截；
9. 在「系统集成」展示 Token 与 API 文档，用 curl 演示 201 与重放 200。

## 10. 已知边界

- 应用时区为 UTC；页面时间、手工录入时间都按 UTC 显示/解释。
- 配额只按自然月累计，不做峰谷电价、需量电费、分时费率。
- 单位电耗只按合格报工数，不按入库数；返工、报废不计入分母。
- 环境阈值只做越界分级，不做趋势预测、不做空调联动。
- 数据由网关或手工写入，系统不主动轮询 Modbus/OPC UA；现场需边缘网关转 HTTP。
- 演示 Token/种子数据仅用于演示，对外交付前应撤销 Token、替换为真实表计编码。
- 无表计/无传感器时页面正常显示空态，不报错。
- 本功能不替代能源管理系统（EMS），只做 MES 侧的单位能耗与车间环境关联。

## 11. 排障

| 现象 | 排查 |
| --- | --- |
| 页面 302 回工作台 | 当前账号没有 `energy.view`；用 admin/eq/plan/lead，或补角色权限 |
| 手工保存提示「读数时间 必须早于或等于 now」 | 表单按 UTC；把输入时间改成当前 UTC，或改由 API 传带时区 ISO 时间 |
| API 401 | Token 缺失/失效/过期；重新签发并确认能力含 `iot` |
| API 403 | Token 只有 `read`，没有 `write/iot`；换有写能力的 Token |
| API 422 表计不存在 | 表计编码没建或已停用；先在能源页确认编码 |
| 单位电耗显示「—」 | 窗口内没有合格报工，分母为 0 |
| 区间消费为 0 | 本次累计读数 ≤ 上一条；检查是否换表回零或录错表 |
| 环境一直正常 | 检查点位阈值是否配得过宽，粒子上限是否为空 |

## 12. 相关文件

- 迁移：`app/Modules/Mes/Database/Migrations/2026_12_03_000016_create_mes_energy_environment_tables.php`
- 模型：`app/Modules/Mes/Models/{EnergyMeter,EnergyReading,EnvironmentSensor,EnvironmentReading}.php`
- 服务：`app/Modules/Mes/Services/EnergyService.php`
- 控制器：`app/Modules/Mes/Http/Controllers/EnergyController.php`
- 页面：`app/Modules/Mes/Resources/views/energy/index.blade.php`
- 开放 API：`app/Modules/Mes/Http/Controllers/Api/IntegrationApiController.php`
- 路由：`app/Modules/Mes/Routes/{web,api}.php`
- 演示种子：`C:\Temp\mes-energy-seed.php`
- 冒烟：`C:\Temp\mes-energy-smoke.php`
