# MES 生产经理工作台使用说明

> 版本：2026-12-07  
> 路由：`GET /mes/workbench/pm`  
> 代码：`WorkbenchController` + `ProductionManagerWorkbenchService` + `workbench/pm.blade.php`

## 1. 定位

生产经理工作台不是“报表墙”，而是生产经理每天打开系统后的**决策首屏**：

- 先看结果：计划达成、交期风险、一次合格、异常闭环；
- 再看瓶颈：计划 vs 实际趋势、停机 Pareto、缺陷 Top5；
- 最后直接处理：未关闭安灯、临期/逾期工单、待生效 ECN，以及重点工单表。

页面按“4 个 KPI + 2 张分析图 + 1 个行动队列 + 1 张重点工单表”组织，避免把 15 个岗位都塞进同一张通用看板。

## 2. 入口与权限

- 生产经理登录后，`DashboardController` 默认落到 `/mes/workbench/pm`。
- 直接访问该路由时，只允许 `production_manager` 和 `admin`；其他岗位返回 403。
- 组织视角由顶部“组织视角”控制；账号自身的数据范围由 `DataScope` 控制，切换视角不能绕过账号边界。

## 3. KPI 口径

| KPI | 口径 | 数据来源 |
| --- | --- | --- |
| 计划达成率 | 近 14 天实际合格产出 ÷ 已开工/已完工工单按计划窗口日均分摊的计划量 | `production_reports.ok_qty`、`work_orders.plan_qty/plan_start/plan_end` |
| 交期风险 | `released/in_progress` 中已逾期或 3 天内到期的工单数 | `work_orders.plan_end/status` |
| 一次合格率 | 近 14 天检验 `pass ÷ (pass + fail)`；没有检验时回退报工良率 | `inspections.result`、`production_reports` |
| 异常闭环率 | 近 14 天安灯 `resolved ÷ total` | `andon_calls.status` |

补充说明：

- 计划达成率只统计已开工/已完工工单，草稿和仅下达未开工的工单不进入分母，避免“计划被未开工工单稀释”。
- 交期风险把“已逾期”和“3 天内到期”分开显示；红色只用于逾期，黄色用于临期。
- 一次合格率优先使用检验结论，不用报工不良数替代，避免把“报工不良”误当成“检验不合格”。
- 异常闭环率按安灯新增时间统计，已关闭数只算 `resolved`，`acknowledged` 仍算未闭环。

## 4. 图表

### 4.1 近 14 天计划 vs 实际

- 柱：每日实际合格产出；
- 虚线：每日计划产出；
- 右上角：峰值件/日；
- 底部：14 天实际合计、计划合计、达成率。

计划量按工单 `plan_start` 到 `plan_end` 的日历天数均摊；周末不特殊剔除，演示环境按自然日展示。

### 4.2 停机原因 Pareto

- 近 14 天 `equipment_repairs.down_minutes` 按 `downtime_reason` 汇总；
- 柱：各类停机分钟；
- 线：累计占比；
- 右上角 Top3 占比，用于判断前几类原因是否已覆盖大部分停机。

### 4.3 缺陷 Top5

- 近 14 天 `defects.qty` 按缺陷代码合并；
- 显示 Top5 数量、合计和 Top5 占比；
- 不区分工单，避免同一缺陷在多张工单上被拆散。

## 5. 今日行动与重点工单

“今日行动”按优先级最多 6 条：

1. 未关闭安灯（`open/acknowledged`），按严重度和等待时长排序；
2. 逾期或 3 天内到期的工单；
3. 待生效 ECN（`draft/reviewing`）。

“重点工单”只列未完工工单，按交期最近排序，显示完成进度、交期、风险标签和状态；最多 8 张。

## 6. 演示数据

演示数据由以下 seeder 维护：

```bash
php artisan db:seed --class="App\Modules\Mes\Database\Seeders\DemoSeeder" --database=mes --force
php artisan db:seed --class="App\Modules\Mes\Database\Seeders\WorkbenchDemoSeeder" --database=mes --force
php artisan db:seed --class="App\Modules\Mes\Database\Seeders\OqcBackfillSeeder" --database=mes --force
```

`WorkbenchDemoSeeder` 负责：

- 把工单完成数回填到近 14 天 `production_reports`，保证报工合计等于工单完成数；
- 补 6 起不同状态的 Andon，保证闭环率不是 0，并让“今日行动”有真实待办；
- 补近 14 天设备停机记录，保证 Pareto 有数据；
- 把已判定检验单的 `inspected_at` 铺到近 14 天，避免一次合格率 spark 只有最后一天。

当前演示口径（生产经理组织范围）：

- 计划达成率约 92.5%；
- 交期风险 4 单（逾期 0，3 天内 4）；
- 一次合格率约 95.8%；
- 异常闭环率约 33.3%；
- 停机 Pareto 合计约 1,145 分钟；
- 缺陷 Top5 合计 59 件。

数值会随演示数据和日期变化，以上仅用于验收时判断页面是否有数据。

## 7. 冒烟

```powershell
pwsh -NoProfile -File tools\smoke-mes-pm-workbench.ps1
```

脚本会验证：

- admin / production_manager 访问 `/mes/workbench/pm` 返回 200；
- operator 访问返回 403；
- 页面包含 4 个 KPI、两张图、今日行动、重点工单；
- 页面包含 `workbench-pm.css` 和本地 Chart.js；
- 计划达成率、异常闭环率不是 0。

## 8. 部署注意

生产环境每天 00:00 会执行 `demo:reset`，用 `/var/lib/demo-baseline/mes.sqlite` 覆盖运行库。因此：

1. 先在生产备份 `database/mes.sqlite`；
2. 同步代码和新 seeder；
3. 执行演示数据 seeder；
4. 验证 `/mes/workbench/pm` 与 KPI；
5. **最后刷新 `/var/lib/demo-baseline/mes.sqlite`**，否则次日 00:00 会回退到旧数据。
