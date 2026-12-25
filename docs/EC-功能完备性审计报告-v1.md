# EC 演示系统功能完备性审计报告 v1

> 审计日期：2026-12-25
> 审计对象：`E:\demo-website` 仓库内 `app/Modules/Ec`（多平台电商统一管理演示系统）
> 对照基线：`config/products.php` 中 EC 卡片介绍（tagline / description / features 8 项）、`docs/EC-产品规划书.md`（34 页 / 32 权限 / 11 岗位）
> 审计口径：路由是否注册、控制器是否有对应动作、视图是否有可操作入口（表单/按钮）、种子数据是否可走通、权限是否授权；只读展示与可操作演示分开判定。
> 结论摘要：**当前 EC 业务域以「只读列表 + 少量主数据编辑」为主，店铺/商品/SKU/库存/客户/财务等核心业务动作多数仅有数据壳，缺少新建、编辑、上下架、发货、处理、单据等可操作入口；与首页介绍的「统一后台可操作演示」承诺存在明显差距。**

---

## 1. 审计方法与证据来源

| 类别 | 证据位置 |
|---|---|
| 首页承诺功能 | `config/products.php`（ec 段 244–282 行，features 8 项） |
| 路由清单 | `app/Modules/Ec/Routes/web.php`（共 39 条路由，其中业务写操作仅 6 条） |
| 控制器 | `app/Modules/Ec/Http\Controllers\*.php`（19 个控制器） |
| 视图 | `app/Modules/Ec/Resources\views\**`（38 个 blade） |
| 数据表与字段 | `app/Modules/Ec/Database/Migrations/2026_12_10_000003_create_ec_business_tables.php` |
| 演示数据 | `app/Modules/Ec/Database/Seeders/DemoDataSeeder.php` |
| 权限/角色 | `PermissionSeeder.php`（34 项）、`RoleSeeder.php`（11 角色授权） |
| 本地库实测计数 | `database/ec.sqlite`（实测表行数，见第 5 节） |
| 既有测试 | `tests/Feature/Ec/MatrixTest.php`（仅覆盖登录、权限隔离、骨架渲染，未覆盖业务操作链路） |

**判定等级**
- ✅ 可操作演示：有入口（按钮/表单）→ 有路由 → 有控制器写逻辑 → 有演示数据可走通。
- 🟡 部分可用：只读展示可用，或仅有后端动作但页面无入口；数据可看但不能在界面上操作。
- ❌ 缺失：无路由/无控制器/无视图，或页面为空壳。

---

## 2. 首页介绍功能 vs 实现状态总表

> 对照 `config/products.php` features 8 项逐条审计。

| # | 首页承诺（features 原文） | 状态 | 现状说明 | 主要缺口 |
|---|---|---|---|---|
| F1 | 多平台店铺档案、授权状态与凭证脱敏展示 | 🟡 | 平台列表/详情、店铺列表/详情/编辑、凭证脱敏列表均为只读；店铺编辑仅能改名称/联系人/电话/地址/状态 | 无「新建店铺」；无「关闭/停用店铺」列表操作；凭证无维护/授权状态变更入口；店铺类型、负责人、店铺编码等字段不可编辑 |
| F2 | 商品 SPU/SKU、品牌分类与平台 SKU 映射 | ❌ | SPU 列表/详情/基础编辑可用；SKU、品牌、分类、图片、映射均为只读或空壳 | 无新建 SPU；无 SKU 增删改（编码/条码/规格/成本价/售价/重量/库存）；无商品图片上传与主图设置；无品牌/分类维护；无「把 SKU 上架到选定店铺」的映射新建；无上架/下架/发布操作 |
| F3 | 统一订单池、订单详情、支付与状态时间线 | 🟡 | 订单列表/详情只读；明细、地址、支付、状态日志已查出但未在详情页完整渲染 | 无付款确认、无取消/关闭订单、无备注；订单详情未渲染状态时间线与支付记录；无搜索筛选 |
| F4 | 履约发货、异常订单与售后状态流转 | 🟡 | 异常订单列表只读；履约发货、售后处理后端 POST 已存在，但详情页**没有任何表单/按钮**，界面无法触发 | 发货入口缺失（仓库/物流/运单号表单未渲染）；售后通过/拒绝/完成表单未渲染；售后进度、退货物流单号不可演示 |
| F5 | 多仓库存、库存单据、预留、预警与同步日志 | ❌ | 库存台账、仓库、预警、同步日志只读；**库存单据/流水/预留实测为 0 条** | 无出入库/调拨/盘点单据新建与处理；无库存数量调整；预留库存不可演示；单据详情页空壳 |
| F6 | 客户档案与分组、财务流水、对账与结算台账 | 🟡 | 客户列表、分组列表、流水、对账、结算均为只读表格 | 客户无详情/编辑/新建；分组无新建/编辑/客户绑定；对账无确认、结算无到账登记动作；财务流水仅 5 条 |
| F7 | 销售、商品库存、售后时效三张经营报表 | 🟡 | 三张报表为纯 HTML 表格，数据来自本库 | 无 Chart.js 图表（规划书要求）；无平台/店铺/时间筛选；无排行口径与导出；售后时效按类型聚合，无订单级明细 |
| F8 | 岗位角色权限、操作审计与本地模拟同步任务 | ✅ | 11 岗位/角色/账号、通知、聊天室、AI 助手、审计只读、集成模拟同步可触发，骨架与隔离较完整 | 审计日志动作覆盖不全（业务写动作未全部落审计）；同步任务只有成功一种演示结果 |

**总体可演示度：F8 基本达标；F1/F3/F4/F6 为「只读可看、动作缺失」；F2/F5 为核心空壳。**

---

## 3. 逐模块差距明细

### 3.1 平台档案（Platform）

| 项 | 现状 | 证据 | 缺口 |
|---|---|---|---|
| 平台列表 | ✅ 只读表格，含店铺数 | `PlatformController@index`，路由 `ec.platform.index` | 无平台新建/编辑/停用（`platform.manage` 权限已授但无对应动作页） |
| 平台详情 | ✅ 只读，关联店铺 | `PlatformController@show` | 能力字段以 JSON 原文展示，未做可读化 |
| 平台链接引导 | ✅ 可添加自定义平台 | `PlatformController@storeGuide`，`platform/guides.blade.php` | 自定义平台无编辑/删除；预设平台外链不可改 |

### 3.2 店铺管理（Shop）—— 用户重点反馈模块

| 项 | 现状 | 证据 | 缺口 |
|---|---|---|---|
| 店铺列表 | 🟡 只读 5 行，仅「查看/编辑」按钮 | `ShopController@index`；`resource/index.blade.php` 仅渲染 `detailRoute`/`editRoute` | **无「新建店铺」按钮与路由**；**无「关闭/停用店铺」操作按钮**；列表无平台/授权状态筛选 |
| 店铺详情 | 🟡 基础信息 + 最近订单 | `ShopController@show` | 缺凭证摘要、库存/售后概况、最近同步游标；详情页无操作区 |
| 店铺编辑 | 🟡 仅 6 个字段可改 | `ShopController@update`；`shop/edit.blade.php` | 缺店铺编码、所属平台、店铺类型、负责人、授权状态、备注/设置 JSON 字段；无保存后回显校验 |
| 店铺凭证 | 🟡 脱敏只读 | `ShopController@credentials` | **`credential.manage` 已授予平台接入专员，但无凭证维护/授权变更路由与表单**；过期时间不可演示续期 |
| 新建店铺 | ❌ 缺失 | 路由无 `shops.create` / `shops.store`；控制器无 `create`/`store` | 需补齐表单：平台、店铺名、类型、联系人、电话、地址、负责人 |
| 关闭店铺 | ❌ 缺失 | 无 `shops/{id}/close` 路由与动作 | 需补齐停用/关闭（经营状态与授权状态分离记录），并写状态日志/审计 |

### 3.3 商品中心（Product）—— 用户重点反馈模块

| 项 | 现状 | 证据 | 缺口 |
|---|---|---|---|
| 商品列表 | 🟡 只读 20 行 | `ProductController@index` | **无「新建商品(SPU)」按钮/路由**；无品牌/分类/平台/上下架状态/关键字筛选 |
| 商品详情 | 🟡 SPU 信息 + SKU 表 + 映射入口 | `ProductController@show` | **未展示商品图片**；SKU 行无库存/成本/条码展开；无图片墙 |
| SPU 编辑 | 🟡 仅名称/品牌/分类/单位/描述/状态 | `ProductController@update`；`product/edit.blade.php` | 缺主图、重量、体积、单位换算；无保存校验回显 |
| SKU 管理 | ❌ 缺失 | 无 `products/{id}/skus` 路由；控制器无 SKU 动作；无 SKU 视图 | **不能新增/编辑/删除 SKU**；不能改 SKU 编码、条码、规格、成本价、售价、重量、状态、库存数量 |
| 商品图片 | ❌ 缺失 | `product_images` 表实测 **0 行**；`products.main_image` 全部为 null；代码与视图无任何图片读取/上传 | 无图片上传（`enctype=multipart/form-data`）、主图标记、图片排序、删除；无本地演示图占位 |
| 品牌/分类 | ❌ 只读壳 | 无品牌/分类列表与维护路由 | 无品牌、分类的新建/编辑/停用 |
| 平台映射/上架 | ❌ 只读壳 | `ProductController@listings`；`product.listing.manage`、`product.publish` 权限已授但无写路由 | **不能将商品/SKU 上架到选定店铺**；无映射新建表单（选店铺、填平台 SKU、平台货号、链接）；无上架/下架/发布/撤回动作；无失败原因回填 |
| 价格/库存编辑 | ❌ 缺失 | SKU 售价 `sale_price`、库存 `stock_qty` 无任何编辑入口 | 价格、库存需在 SKU 动作中可改，并联动库存台账 |

### 3.4 订单与履约（Order / Fulfillment）

| 项 | 现状 | 证据 | 缺口 |
|---|---|---|---|
| 订单列表 | 🟡 只读 60 行 | `OrderController@index` | 无订单号/买家/店铺/状态/售后标记/异常标记筛选；无时间范围 |
| 订单详情 | 🟡 信息 + 明细 | `OrderController@show` | **状态日志时间线未渲染**；支付记录、收货地址完整度、备注、关联售后未完整展示；详情无操作区 |
| 付款确认 | ❌ 缺失 | 无 `orders/{id}/pay` 路由 | 待支付订单不能在界面上付款，状态机无法从「待支付」推进 |
| 履约发货 | 🟡 后端在、入口无 | `OrderController@fulfillment`（POST `order.fulfillment`）；视图中**无表单/按钮**（全局检索无 `order.fulfillment` 表单） | 订单详情需渲染发货表单（仓库、物流公司、运单号）；发货后扣减预留/可用库存并写流水与状态日志 |
| 异常订单 | 🟡 只读聚合 | `OrderController@exceptions` | 异常原因、处理动作缺失；不能标记已处理 |
| 取消/关闭订单 | ❌ 缺失 | 无对应路由 | 待支付可关闭、已付款取消进入售后/异常的演示缺失 |

### 3.5 售后中心（Aftersale）

| 项 | 现状 | 证据 | 缺口 |
|---|---|---|---|
| 售后列表 | 🟡 只读 8 行 | `AftersaleController@index` | 无类型/状态/原因筛选 |
| 售后详情 | 🟡 只读 | `AftersaleController@show` | 售后明细行、凭证、原商品、处理进度时间线未展示 |
| 售后处理 | 🟡 后端在、入口无 | `AftersaleController@process`（POST `aftersale.process`）；视图无通过/拒绝/完成表单 | 详情需渲染处理表单（通过/拒绝/完成、处理备注、退货物流单号）；状态机 `已申请→待审核→已通过→处理中→已完成/已拒绝` 未完整落地 |
| 售后新建 | ❌ 缺失 | 无由订单发起售后的入口 | 演示链路不能从订单转售后 |

### 3.6 库存仓储（Inventory）

| 项 | 现状 | 证据 | 实测数据 | 缺口 |
|---|---|---|---|---|
| 库存台账 | 🟡 只读 40 行 | `InventoryController@index` | 40 | 无 SKU/仓库筛选；不能手工调整库存 |
| 库存单据 | ❌ 空壳 | `InventoryController@documents` / `documentShow` | **单据 0 行、流水 0 行** | 无入库/出库/调拨/盘点单据新建、审核、处理；单据明细 SKU、数量、单价不可录 |
| 仓库列表 | 🟡 只读 2 行 | `InventoryController@warehouses` | 2 | 无仓库新建/编辑/负责人维护 |
| 库存预警 | 🟡 只读 | `InventoryController@warnings` | — | 无预警处理动作；阈值不可调 |
| 预留库存 | ❌ 空壳 | `inventory_reservations` 表 **0 行** | 0 | 订单占用预留、发货扣减、取消释放的演示缺失 |
| 库存同步日志 | 🟡 只读 5 行 | `InventoryController@syncLogs` | 5 | 无手动重推；差异展示不足 |

### 3.7 客户与财务（Customer / Finance）

| 项 | 现状 | 证据 | 缺口 |
|---|---|---|---|
| 客户列表 | 🟡 只读 20 行 | `CustomerController@index` | 无详情页；无新建/编辑/分组调整；无关键字/分组筛选 |
| 客户分组 | 🟡 只读 4 行 | `CustomerController@groups` | **`customer.manage` 已授客服，但无分组新建/编辑/规则维护表单** |
| 财务流水 | 🟡 只读 5 行 | `FinanceController@transactions` | 无类型/店铺/时间筛选；流水偏少 |
| 店铺对账 | 🟡 只读 5 行 | `FinanceController@reconciles` | 无对账确认/差异处理动作 |
| 平台结算 | 🟡 只读 5 行 | `FinanceController@settlements` | 无结算申请/到账登记动作 |

### 3.8 集成、报表与系统（Integration / Report / Console）

| 项 | 现状 | 证据 | 缺口 |
|---|---|---|---|
| 集成同步 | ✅ 可触发模拟同步 | `IntegrationController@sync`；`integration/index.blade.php` 有表单 | 同步结果只有「成功」；无失败演示、无任务明细日志展开 |
| 销售报表 | 🟡 纯表格 | `ReportController@sales`；`report/sales.blade.php` | 无趋势图、无店铺/时间筛选、无导出 |
| 商品库存报表 | 🟡 纯表格，按库存升序 | `ReportController@products` | 无销量排行/周转/滞销口径；无图表 |
| 售后时效报表 | 🟡 纯表格 | `ReportController@aftersale` | 无发货时效、异常占比；无图表 |
| 系统管理 | ✅ 复用统一后台 | `console/*` 视图；用户/部门/岗位/角色/审计/参数 | 业务动作审计落库不全；详见 3.10 |

### 3.9 布局与交互通用问题

1. **通用列表页无操作区扩展**：`resource/index.blade.php` 只支持「查看 / 编辑」两个按钮，没有预留「新建、关闭、上架、发货、处理」等动作位。
2. **通用详情页无操作区**：`resource/show.blade.php` 只有信息面板 + 关联明细表，没有表单/按钮插槽，导致后端已有的发货、售后处理动作无法挂接。
3. **列表普遍缺搜索/筛选**：店铺、商品、订单、客户、库存、售后、财务列表均无筛选表单与查询参数。
4. **空状态通用文案**：仅「暂无演示数据」，未引导下一步操作。
5. **离线资源一致**：CSS/JS/Font Awesome 本地托管，未发现公网 CDN（符合基线）。

### 3.10 权限与审计一致性

| 权限码 | 授权岗位 | 对应可操作动作 | 缺口 |
|---|---|---|---|
| `shop.manage` | 运营主管、店铺运营 | 店铺编辑 ✅ | 新建店铺、关闭店铺动作缺失 |
| `credential.manage` | 平台接入专员 | 无 | 凭证维护路由/表单缺失 |
| `product.master.manage` | 商品专员 | SPU 基础编辑 🟡 | SKU、品牌、分类、图片维护缺失 |
| `product.listing.manage` | 店铺运营 | 无 | 映射维护路由/表单缺失 |
| `product.publish` | 运营主管、店铺运营 | 无 | 上架/下架动作缺失 |
| `order.ship` | 履约专员 | 后端 POST 🟡 | 页面入口表单缺失 |
| `aftersale.process` | 客服专员 | 后端 POST 🟡 | 页面入口表单缺失 |
| `inventory.document.manage` | 仓储主管、履约专员 | 无 | 单据新建/处理路由/表单缺失 |
| `customer.manage` | 客服专员 | 无 | 分组/客户维护表单缺失 |
| `inventory.document.manage` 等写动作 | — | — | 操作未写入 `audit_logs`（审计只记录少量动作） |

---

## 4. 路由覆盖缺口（规划书 34 页对照）

| 规划编号 | 页面/动作 | 路由现状 | 结论 |
|---|---|---|---|
| EC-05 店铺列表 | 有 | ✅ | 缺新建/关闭动作 |
| EC-06 店铺新建/编辑 | 仅编辑 | ❌ 新建缺失 | 需补 `create/store` |
| EC-08 店铺凭证 | 查看有，维护无 | ❌ 维护缺失 | 需补凭证表单 |
| EC-09 商品列表 | 有 | ✅ | 缺新建与筛选 |
| EC-10 商品新建/编辑 | 仅编辑 | ❌ 新建缺失 | 需补 `create/store` |
| EC-12 SKU 管理 | 无 | ❌ | 需补 SKU 列表/新增/编辑/删除 |
| EC-13 映射/上架记录 | 只读 | ❌ 动作缺失 | 需补映射新建、上架/下架 |
| EC-16 履约发货 | POST 在、表单无 | 🟡 | 需补详情发货表单 |
| EC-19 售后处理 | POST 在、表单无 | 🟡 | 需补处理表单 |
| EC-21/22 库存单据 | 列表/详情空壳 | ❌ | 需补单据新建/明细/处理 |
| EC-27 客户分组 | 只读 | ❌ | 需补分组维护 |
| EC-28~30 财务台账 | 只读 | 🟡 | 确认/到账动作可选 |
| EC-31~33 报表 | 纯表格 | 🟡 | 图表/筛选/导出待补 |

---

## 5. 演示数据实测缺口（本地 `database/ec.sqlite`）

| 表 | 实测行数 | 规划口径 | 缺口 |
|---|---|---|---|
| platforms | 3 | 3 | 达标 |
| shops | 5 | 5 | 达标 |
| shop_credentials | 5 | 5 | 达标 |
| brands / categories | 4 / 8 | 4 / 8 | 达标 |
| products (SPU) | 20 | 40 | 偏少（可后续补） |
| product_skus | 40 | 100 | 偏少 |
| **product_images** | **0** | 每 SPU 主图 + 多图 | **缺失，需补本地占位图** |
| platform_sku_mappings | 40 | 每 SKU 至少一店 | 达标但无未映射/失败样例 |
| platform_orders | 60 | 150 | 偏少；状态覆盖不全 |
| order_items / addresses / payments / logs | 60 / 60 / 60 / 60 | 与订单一致 | 达标 |
| fulfillment_orders | 36 | 按状态覆盖 | 部分状态缺样例 |
| after_sales | 8 | 12 | 偏少，类型/状态覆盖不全 |
| warehouses | 2 | 2 | 达标 |
| inventories | 40 | 按 SKU×仓 | 达标 |
| **inventory_documents** | **0** | 出入库/调拨/盘点各类型 | **缺失** |
| **inventory_flows** | **0** | 每单据流水 | **缺失** |
| **inventory_reservations** | **0** | 占用预留 | **缺失** |
| inventory_sync_logs | 5 | 成功 + 一次失败 | 失败样例缺失 |
| customers | 20 | 60 | 偏少 |
| customer_groups | 4 | 4 | 达标 |
| financial_transactions | 5 | 180 | **严重偏少** |
| reconciles / settlements | 5 / 5 | 近 2 期 | 偏少 |
| sync_tasks / cursors | 15 / 15 | 达标 | 缺失败任务 |
| audit_logs | 55 | 操作追加 | 写动作覆盖不全 |

---

## 5.5 扩展域现状（原 v1 规划排除项，本轮纳入）

> 按最新口径，以下域从「不做」调整为「本轮规划并实现演示级能力；真实平台依赖部分先做适配器、接口与本地页面」。当前代码/库内现状如下。

| 扩展域 | 现状（代码 / 数据表 / 页面） | 参考目录依据（`D:\ddwl-soho`） |
|---|---|---|
| 多币种与汇率 | ❌ 无 `currencies`/`exchange_rates` 表；订单与结算无币种/原币金额字段；无币种/汇率页面；`config/ec.php` 仅固定 CNY | `Currency`、`ExchangeRate`、`TaxEntity`、`TaxRate`、`OrderAdjustment` |
| 采购补货 | ❌ 无供应商、补货申请、采购单、到货、入库、安全库存表与页面；无补货建议逻辑 | `Procurement` 控制器组（Request/Plan/Order/Arrival/Inbound/SafeStock/Supplier） |
| 促销规则引擎 | ❌ 无促销活动、优惠券、领取使用、定价规则表与页面；订单优惠为静态字段 | `Promotion`、`Coupon`、`CouponUsage`、`PriceRule`、`PriceChangeRequest/Task` |
| 批次 / 库位 | ❌ 无库位、批次、批次库存表；库存仅到 SKU×仓库；无批次效期 | `WarehouseLocation`、`InventoryBatch`、`InventoryTransaction` |
| 包裹打包台 | ❌ 无包裹、包裹明细、物流公司、配送方式/运费模板表；履约单未拆包；无拣货/复核/打包/发货任务台 | `OrderPackage`、`Package`、`FulfillmentItem`、`ExpressCompany`、`LogisticsCompany`、`ShippingMethod/Template`；`Fulfillment` 控制器组 |
| 多租户 | ❌ 无 `tenants` 表与 `tenant_id` 数据范围字段；无租户页面 | `Tenant`、`UserDataScope`、`UserShopLimit` |
| 审批流引擎 | ❌ 无流程定义、审批实例、节点记录表；采购/改价/发布/退款/取消等无审批环节 | `ApprovalFlow`、`ApprovalInstance`；`Approval` 控制器组（价格/发布/退款/取消/库存/财务差异） |
| 平台对接适配层 | ❌ 无 `Contracts` 适配器目录；无平台账号、API 日志、Webhook 事件、令牌刷新日志、状态映射表；同步仅写本地任务记录 | `Contracts` 9 个适配器接口；`PlatformAccount`、`PlatformApiLog`、`WebhookEventLog`、`TokenRefreshLog`、`PlatformStatusMapping`、`IntegrationInbox` |

**结论**：上述域当前为空白，需在规划中新增数据表、模型/服务、控制器、视图、种子与适配层；真实对接部分以「接口契约 + 本地模拟适配器 + 调用日志 + 本地页面」先行落地，预留真实 HTTP 切换开关。

## 6. 非阻断性技术债（不影响本次演示目标，列入后续）

1. 业务域无 Eloquent 模型，全部走 `DB::connection('ec')->table()` 门面，规则校验、关联、事件复用成本较高。
2. 金额/库存口径在控制器内散落，未沉淀到 Service 层（仅仪表盘、AI 有 Service）。
3. 状态机以字符串散列，未集中枚举类；订单/售后/发布状态流转缺少统一校验。
4. 报表 SQL 与视图紧耦合，无筛选参数对象。
5. 既有 Feature 测试未覆盖任何业务写操作，回归只能靠走查脚本。

---

## 7. 审计结论

1. **骨架与权限隔离达标**：登录、11 岗位、菜单收敛、通知/聊天室/AI、统一后台、Guard 隔离、离线资源符合基线要求。
2. **业务可操作性不达标**：店铺、商品/SKU、库存单据、客户分组四条主线缺少新建/编辑/上下架/处理入口；发货与售后处理后端已写但页面无入口；商品图片、库存单据/流水/预留演示数据为空。
3. **与首页介绍的差距集中在「可操作演示」**：F1、F2、F4、F5、F6 的承诺动作无法在界面上走通；F3、F7 展示不完整。
4. 后续更新应优先补齐 **P0 可走通主链路**（店铺新建/关闭、商品与 SKU 维护、图片、上架映射、发货、售后处理、库存单据），再补 **P1 数据完整度与筛选/报表**，最后处理技术债与测试覆盖。

> 配套交付：`docs/EC-更新规划书-v2.md`（方案与分期）、`docs/EC-更新任务清单-v2.md`（可执行任务拆解）。
