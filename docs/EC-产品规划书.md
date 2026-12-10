# EC 产品规划书（多电商平台 · 多店铺统一管理演示系统）

> 版本：v1.0（规划草案，**本轮不写实现代码**）
> 日期：2026-12-10
> 基线工程：`E:\demo-website`（现有五套演示系统：ERP / PM / Shop / MES / HR）
> 参考目录：`D:\ddwl-soho`（Laravel 12 多平台电商店铺统一管理系统，功能与数据模型参考来源）
> 部署目标：沿用现有演示站 `http://123.207.233.94` 同一 Laravel 12 工程、同一 PHP-FPM、同一 Nginx，作为第六套独立演示系统接入。

---

## 第 0 章｜定位与边界

### 0.1 一句话定位

面向多平台开店商家的**统一后台演示**：把淘宝/京东/抖音小店等多个平台、多个店铺的商品、商品上架映射、订单、履约、库存、售后、客户和结算对账集中到一个后台查看和操作；平台差异由本地模拟适配器屏蔽，演示不接真实平台。

建议对外名称（门户卡片与系统标题默认值）：

- 产品代号：`ec`（e-commerce central，避免与现有 `shop` 门店 POS 系统混淆）
- 展示名：**多平台电商统一管理**
- 简称：`EC`
- 一句话标语：`平台店铺 · 商品映射 · 订单履约 · 库存同步 · 结算对账`
- 演示公司人设：`连锁多店铺电商（演示）`

> 代号、展示名、主题色在 `config/products.php` 单一事实来源中配置；代码、路由、视图、资产、数据库连接、Guard 一律使用 `ec`，任何页面不得硬编码产品中文名。

### 0.2 与现有五套系统的关系

| 系统 | 管什么 | 与 EC 的边界 |
|---|---|---|
| ERP（电子制造） | 自有工厂的销售、采购、生产、库存、财务 | EC 不做生产计划、BOM、工单、质量检验 |
| PM（研发项目） | 项目、任务、工时、文档 | 与 EC 无关 |
| Shop（线下网点 SHOP 管理系统） | 单门店 POS 收银、线下进销存、日结 | EC 管线上多平台多店铺；**不共用数据库、不共用登录态、不互相调用库存表** |
| MES | 车间工单、报工、设备、追溯 | EC 不涉及制造执行 |
| HR | 组织、员工、考勤、薪酬 | EC 自带本系统演示用户与部门岗位，不接 HR 库 |
| **EC（新增）** | 多平台店铺、商品/SKU 与平台映射、平台订单、履约、售后、库存同步、客户、结算对账、经营报表 | 只服务演示后台与本地模拟数据 |

EC 与 Shop 都有“商品、库存、订单、供应商/采购”概念，但必须按现有五系统原则独立实现：独立 SQLite 库、独立 Guard、独立用户体系、模块目录内闭环；代码模式可以参考 Shop，数据表和服务类不得跨库 join、不得跨系统调用。

### 0.3 MVP 边界：演示版做什么、不做什么

**做（演示可点通、可走查）**

- 平台与店铺档案、授权状态、店铺凭证的**本地演示展示**（Token 脱敏存储与展示，不发起真实 OAuth）。
- 商品 SPU/SKU、品牌、分类、图片、平台 SKU 映射、上架记录的本地维护。
- 平台订单统一列表、订单详情、支付/状态日志、履约发货、异常订单查看。
- 售后单统一受理、审核、退款/退货/换货状态流转（演示流程，不接真实退款通道）。
- 多仓库存、库存单据、库存流水、预留库存、库存预警、库存同步日志。
- 客户档案与客户分组。
- 财务流水、店铺对账、平台结算的演示台账。
- 经营报表：按平台/店铺/SKU 的销售、商品排行、库存周转、售后率、发货时效。
- 本地“同步”动作：模拟拉取订单/商品/库存，写入同步任务与日志；不访问外部平台。
- 角色权限、操作审计、站内通知、演示账号登录。

**不做（本轮规划排除，列入后续可选）**

- 真实平台 OAuth、真实 Webhook 接收、Token 自动刷新、真实 API 调用与重试。
- Filament 后台、Tailwind/Vite 前端构建、Horizon/队列守护、Sanctum 开放 API 与前后端分离。
- 多租户隔离、租户数据表、数据范围（UserDataScope）、审批流引擎、安全中心 MFA/IP 白名单/登录锁定。
- 采购计划/采购审批/安全库存补货、定价审批与价格任务、促销/优惠券复杂规则（P2 只保留静态演示位）。
- 多币种、汇率、税务实体与税率表、Excel 批量导入导出（如时间允许，P2 复用现有 `maatwebsite/excel` 仅做导出）。
- 实时在线客服 IM、包裹拆分打包工作台、物流轨迹跟踪接口、图片/媒体库多端复用。

### 0.4 与参考目录 `D:\ddwl-soho` 的取舍原则

参考目录规模为 118 张迁移、100+ 模型、100+ 控制器，面向可接入真实平台的生产原型；演示站必须裁剪到“一条主链路点得通、页面风格与现有五系统一致、离线可运行”的范围。

| 参考目录能力 | 演示版取舍 |
|---|---|
| 平台账号、店铺凭证、授权状态、Token 日志 | 保留档案与状态展示；凭证脱敏；授权流程改为本地演示开关，不接真实授权 |
| 平台订单、订单明细、地址、支付、状态日志 | 保留，作为 EC 订单中心主链路 |
| 拣货/复核/打包/发货多任务工作台 | 合并为履约单一张单据上的状态与操作记录，不拆独立任务队列 |
| 售后主管/客服/验货/收货/换货多控制器 | 合并为售后单一个流程页与状态机 |
| 商品 SPU/SKU、属性、图片、版本、待编辑任务 | 保留 SPU/SKU/图片/映射；版本与待编辑任务 P2 |
| 库存批次、库位、盘点、单据、流水、预留、同步日志 | 保留库存表、单据、流水、预留、预警、同步日志；批次与库位 P2 |
| 促销、优惠券、领取记录 | P2 静态演示，不做规则引擎 |
| 财务流水、对账、结算、退款记录 | 保留简化台账；退款并入售后单 |
| 客户、分组、标签、平台客户账号、聊天 | 保留客户与分组；标签与 IM 排除 |
| 销售/库存/售后/时效/店铺分析等十余张报表 | 合并为 5 张核心报表页 |
| 同步任务、任务日志、库存同步日志、平台 API 日志、Webhook 日志 | 保留任务与业务同步日志；API/Webhook 日志表预留空表或 P2 |
| 审批流、数据范围、安全审计、系统参数、特性开关、导出任务、通知模板 | 只保留操作审计、通知、系统参数；审批/安全/导出任务排除 |
| Filament 资源页、Sanctum API、队列任务、事件/监听器、事件溯源 | 演示版不引入；预留适配器接口形状，供后续扩展 |

---

## 第 1 章｜技术栈与样式对齐基线

### 1.1 必须与现有五系统一致的技术约束

| 项 | 现有基线 | EC 执行口径 |
|---|---|---|
| 后端框架 | Laravel 12，PHP 8.3.x | 同版本，不引入新框架 |
| 数据库 | 每系统一个 SQLite 文件，连接名 = 产品代号 | 独立 `ec.sqlite`，连接 `ec`；模型显式 `$connection = 'ec'` |
| 鉴权 | 每系统独立 Guard，Guard 名 = 产品代号；session key 前缀隔离，不做 SSO | Guard `ec`，Provider `ec_users`；不与其他系统共用登录态 |
| 权限 | ERP/MES/HR/PM 使用 Spatie Laravel Permission 8.x，按 Guard 隔离角色权限 | EC 使用 Spatie，`guard_name = 'ec'`；不采用 Shop 的自建 RBAC 表 |
| 前端 | Blade + Bootstrap 5，离线本地静态资源，原生 JS，无公网 CDN | EC 页面复用 Bootstrap 5、Font Awesome、Chart.js 本地副本；原生 JS；不新增 npm 构建依赖 |
| 布局外壳 | 模块 `layouts/app.blade.php` + `partials/sidebar/navbar/theme-head`；后台系统管理页复用 `resources/views/system/layout.blade.php`；共享 `assets/shared/css/shell.css`、`responsive.css` | 完全沿用同一组织方式与 CSS 变量 `--brand` / `--brand-dark` |
| 静态资源 | `public/assets/{产品代号}/` 下存放本产品 CSS/JS/图标/vendor | 新增 `public/assets/ec/`，vendor 副本与现有产品目录同级 |
| 队列 | 演示站 `QUEUE_CONNECTION=sync`，无 Horizon/Supervisor 业务队列 | 同步动作在请求内完成；异步只设计为任务记录，不跑队列守护 |
| 部署 | `deploy/deploy.sh` 迁移、幂等种子、缓存重建、目录属主与权限、重载 FPM/Nginx | EC 纳入同一部署脚本与六库权限口径 |
| 测试 | PHPUnit，Feature/Unit 分离 | 新增 EC 登录、权限隔离、订单状态机、库存扣减、种子幂等测试 |

### 1.2 明确不引入的参考目录技术

- 不使用 Filament 3 资源/页面/Widgets；后台页面一律 Blade 自建，风格对齐 Shop/MES。
- 不引入 Tailwind CSS 4、Vite 业务打包；现有 `package.json` 仅保留工程现状，EC 不依赖 `npm run build` 才能运行。
- 不部署 Laravel Horizon、数据库队列 Worker、Supervisor 配置；同步模拟在请求或命令中同步落库。
- 不提供对外 Sanctum API 演示；控制器只服务 Web 后台。`app/Modules/Ec/Contracts/` 可预留平台适配器接口形状，但不实现 HTTP 客户端调用。
- 不接入 EasyWeChat、微信、企微等渠道；参考目录中的消息通知只做站内通知表与列表。

### 1.3 视觉与交互一致性要求

- 主题色：建议主色 `#6f42c1`（紫），深色 `#5a379d`；与 ERP 蓝、PM 绿、Shop 橙、MES 青、HR 蓝灰拉开区分。最终色值在门户配置一处调整。
- 页面结构：左侧产品侧栏 + 顶栏（品牌、通知、用户菜单）+ 内容区；移动端沿用抽屉侧栏与表格横向滚动。
- 表格、表单、按钮、分页、提示、空状态、面包屑复用现有 Blade 局部组件与 Bootstrap 类名，不另立设计语言。
- 报表图表复用本地 Chart.js 与现有报表页交互口径；不引入 ECharts/ApexCharts 等新库。
- 所有中文文案、空状态、404 品牌位、登录页、预览页必须通过现有共享组件生成，不在 EC 模块复制一套门户样式。

---

## 第 2 章｜功能域与页面清单

### 2.1 八个功能域

1. **工作台**：今日订单、GMV、待发货、售后待处理、库存预警、同步状态；按平台/店铺筛选。
2. **平台与店铺**：平台档案、店铺档案、授权状态、店铺凭证脱敏展示、店铺同步游标与最近同步时间。
3. **商品中心**：品牌、分类、SPU、SKU、图片、平台 SKU 映射、上架/下架记录。
4. **订单与履约**：统一订单池、订单详情、支付与状态日志、履约发货、异常订单。
5. **售后中心**：退款、退货、换货受理与状态流转、售后原因与处理记录。
6. **库存仓储**：仓库、库存数量、预留库存、出入库/调拨/盘点单据、库存流水、库存预警、库存同步日志。
7. **客户与财务**：客户档案、客户分组；财务流水、店铺对账、平台结算台账。
8. **集成、报表与系统**：本地同步任务与日志、销售/商品/库存/售后/时效报表、角色权限、用户部门岗位、审计日志、站内通知、系统参数与备份入口（复用统一后台）。

### 2.2 页面清单（MVP 共 34 页）

| 编号 | 页面 | 路由前缀（建议） | 关键内容 | 权限点（建议） |
|---|---|---|---|---|
| EC-01 | 登录页 | `ec/login` | 邮箱/用户名 + 密码，演示账号提示 | 公开 |
| EC-02 | 工作台 | `ec/dashboard` | KPI 卡片、近 7 日销售 Chart、待办列表、平台/店铺筛选 | `dashboard.view` |
| EC-03 | 平台列表 | `ec/platforms` | 平台图标、名称、接入状态、店铺数、能力说明 | `platform.view` |
| EC-04 | 平台详情 | `ec/platforms/{id}` | 平台能力、状态映射、关联店铺 | `platform.view` |
| EC-05 | 店铺列表 | `ec/shops` | 店铺名、所属平台、授权状态、负责人、最近同步、库存/订单概况 | `shop.view` |
| EC-06 | 店铺新建/编辑 | `ec/shops/{id}/edit` | 店铺档案、联系方式、经营状态、备注 | `shop.manage` |
| EC-07 | 店铺详情 | `ec/shops/{id}` | 店铺概况、订单/库存/售后摘要、凭证状态 | `shop.view` |
| EC-08 | 店铺凭证 | `ec/shops/{id}/credentials` | App Key/Token 脱敏、过期时间、授权状态；不显示明文 | `credential.view`、`credential.manage` |
| EC-09 | 商品列表 | `ec/products` | SPU 列表、分类/品牌/平台/店铺筛选、上下架状态、库存与价格汇总 | `product.view` |
| EC-10 | 商品新建/编辑 | `ec/products/{id}/edit` | 基本信息、品牌、分类、图片、规格说明 | `product.master.manage` |
| EC-11 | 商品详情 | `ec/products/{id}` | SPU、SKU 表、图片、平台映射、上架记录 | `product.view` |
| EC-12 | SKU 管理 | `ec/products/{id}/skus` | SKU 编码、条码、规格、成本价、售价、重量、库存汇总 | `product.master.manage` |
| EC-13 | 平台映射/上架记录 | `ec/products/{id}/listings` | 平台 SKU、链接、发布状态、发布时间、同步状态 | `product.view`、`product.listing.manage`、`product.publish` |
| EC-14 | 订单列表 | `ec/orders` | 平台单号、店铺、买家、金额、状态、下单时间、售后标记、异常标记 | `order.view` |
| EC-15 | 订单详情 | `ec/orders/{id}` | 明细、收货地址、支付记录、状态时间线、备注、关联售后 | `order.view` |
| EC-16 | 履约发货 | `ec/orders/{id}/fulfillment` | 仓库、商品数量、物流公司、运单号、发货操作与操作人 | `order.ship` |
| EC-17 | 异常订单 | `ec/orders/exceptions` | 未支付超时、地址缺失、库存不足、售后纠纷等聚合列表 | `order.view` |
| EC-18 | 售后列表 | `ec/after-sales` | 售后单号、原订单、类型、原因、状态、金额、处理人 | `aftersale.view` |
| EC-19 | 售后详情/处理 | `ec/after-sales/{id}` | 售后明细、凭证说明、审核通过/拒绝、退款/退货/换货进度 | `aftersale.process` |
| EC-20 | 库存列表 | `ec/inventory` | SKU、仓库、可用/预留/在途/预警上下限、最近变动 | `inventory.view` |
| EC-21 | 库存单据 | `ec/inventory/documents` | 入库、出库、调拨、盘点单据列表与状态 | `inventory.view` |
| EC-22 | 库存单据详情 | `ec/inventory/documents/{id}` | 单据明细、流水、操作人、审核状态 | `inventory.document.manage` |
| EC-23 | 仓库列表 | `ec/warehouses` | 仓库名、地址、负责人、库存 SKU 数、库存金额汇总 | `inventory.view` |
| EC-24 | 库存预警 | `ec/inventory/warnings` | 低于安全库存、临期/滞销提示（演示静态阈值） | `inventory.view` |
| EC-25 | 库存同步日志 | `ec/inventory/sync-logs` | 店铺/SKU、同步方向、数量、状态、时间、消息 | `inventory.sync.view` |
| EC-26 | 客户列表 | `ec/customers` | 昵称、会员分组、累计订单、累计金额、最近下单 | `customer.view` |
| EC-27 | 客户分组 | `ec/customers/groups` | 分组名、人数、规则说明（演示静态标签） | `customer.manage` |
| EC-28 | 财务流水 | `ec/finance/transactions` | 收支类型、店铺、订单/结算单号、金额、渠道、时间 | `finance.view` |
| EC-29 | 店铺对账 | `ec/finance/reconciles` | 店铺、周期、订单金额、退款、佣金、应收、差异、状态 | `finance.view` |
| EC-30 | 平台结算 | `ec/finance/settlements` | 结算单号、平台/店铺、周期、应付金额、结算状态、到账时间 | `finance.view` |
| EC-31 | 销售报表 | `ec/reports/sales` | 按日/平台/店铺销售趋势与排行，Chart.js | `report.view` |
| EC-32 | 商品与库存报表 | `ec/reports/products` | 商品销量排行、库存周转、滞销/预警 SKU | `report.view` |
| EC-33 | 售后与时效报表 | `ec/reports/aftersale` | 售后率、退款金额、发货时效、异常订单占比 | `report.view` |
| EC-34 | 同步任务与日志 | `ec/integration/sync` | 同步对象（订单/商品/库存）、触发方式、状态、耗时、日志明细 | `integration.view`、`integration.sync` |

系统管理类页面（用户、角色、部门、岗位、审计、通知、参数、备份）优先复用统一后台 `SystemConsoleController` 与共享视图；EC 只提供本库的数据适配，不另做一套系统管理皮肤。

### 2.3 路由组织建议

- 路由文件：`app/Modules/Ec/Routes/web.php`，Provider 通过 `loadRoutesFrom` 载入。
- 统一前缀 `/ec`，路由名前缀 `ec.`，视图命名空间 `ec::`。
- 中间件链：`web` → `module:ec` → `product.only:ec` → `auth:ec` → 权限中间件（Spatie `permission:<code>`，Guard 固定 `ec`）。
- 公开路由：`ec/login`、`ec/logout`；其余业务路由必须登录。
- 预览路由由现有 `routes/web.php` 按 `config/products.php` 自动注册 `/ec/preview`，EC 模块不另写门户路由。
- 预计路由数：页面 GET/POST/PUT/DELETE 合计约 48 条；不注册 API 路由。

---

## 第 3 章｜数据模型（MVP 约 38 张表）

### 3.1 表清单与归属

> 所有表建在 `ec.sqlite` 连接上；表名不加 `ec_` 前缀（与现有五系统一致），通过独立库实现隔离。Spatie 权限表沿用标准表名，`guard_name` 固定 `ec`。

**A. 身份与权限（8 张）**

| 表 | 说明 |
|---|---|
| `users` | EC 演示用户：邮箱/用户名、密码、姓名、部门外键、岗位外键、状态、头像；角色由岗位派生，不单独维护用户角色 |
| `departments` | 10 个部门：信息部、运营中心、店铺运营部、商品部、集成运营部、客服部、仓储部、财务部、数据分析部、审计合规部；仓储主管与履约专员同属仓储部 |
| `positions` | 11 个岗位，与角色一一对应：岗位编码 `code` 与角色编码相同，`role_code` 唯一绑定角色；含名称、部门、职责说明、状态、菜单/权限派生依据 |
| `roles` / `permissions` / `model_has_roles` / `model_has_permissions` / `role_has_permissions` | Spatie 标准权限表，Guard `ec`；业务角色与岗位编码一致，系统管理员除外按 `system_admin` 命名 |

**B. 平台与店铺（5 张）**

| 表 | 说明 |
|---|---|
| `platforms` | 平台编码、名称、图标、状态、能力 JSON、排序、备注 |
| `shops` | 店铺编码、平台外键、店铺名称、昵称、店铺类型、联系人、电话、地址、经营状态、授权状态、负责人、最近同步时间、设置 JSON |
| `shop_credentials` | 店铺外键、凭证类型、App Key/Token（脱敏展示）、过期时间、授权状态、最后校验时间、备注；不存真实明文密钥 |
| `platform_sku_mappings` | 商品 SKU、店铺、平台 SKU、平台商品编号、平台链接、发布状态、同步状态、发布时间、失败原因 |
| `sync_cursors` | 店铺 + 同步对象（order/product/inventory）维度的游标、最后同步时间、最后拉取水位 |

**C. 商品中心（5 张）**

| 表 | 说明 |
|---|---|
| `brands` | 品牌编码、名称、备注、状态 |
| `categories` | 商品分类：父级、名称、排序、状态 |
| `products` | SPU：编码、名称、品牌、分类、主图、单位、描述、状态、重量/体积演示字段、上架时间 |
| `product_skus` | SKU：SPU 外键、SKU 编码、条码、规格 JSON、成本价、售价、重量、状态、库存汇总冗余字段 |
| `product_images` | 商品图片：SPU/SKU 外键、路径、排序、主图标记 |

**D. 订单与履约售后（7 张）**

| 表 | 说明 |
|---|---|
| `platform_orders` | 平台订单号、店铺外键、买家昵称、订单金额、优惠、运费、实付、订单状态、支付状态、支付时间、下单/付款/发货/完成时间、异常标记、备注、原始平台数据 JSON（演示快照） |
| `order_items` | 订单外键、SKU/平台 SKU、商品标题、规格、数量、成交价、小计、售后标记 |
| `order_addresses` | 订单外键、收件人、电话、省市区、详细地址、配送方式 |
| `order_payments` | 订单外键、支付渠道、交易号、支付金额、支付状态、支付时间、流水号 |
| `order_status_logs` | 订单外键、状态、操作类型、操作人、备注、时间 |
| `fulfillment_orders` | 订单外键、仓库、履约状态、拣货/复核/打包/发货人及时间、物流公司、运单号、发货备注 |
| `after_sales` | 售后单号、原订单/明细、类型（退款/退货/换货）、原因、凭证说明、状态、申请金额、处理人、处理时间、退换货物流单号（演示） |

**E. 库存仓储（6 张）**

| 表 | 说明 |
|---|---|
| `warehouses` | 仓库编码、名称、地址、负责人、状态 |
| `inventories` | SKU + 仓库唯一约束：可用数量、预留数量、在途数量、安全库存、预警状态、最近变动时间 |
| `inventory_documents` | 单据类型（入库/出库/调拨/盘点）、单号、仓库、对方仓库、状态、操作人、备注、时间 |
| `inventory_document_items` | 单据明细：SKU、数量、成本/单价、备注 |
| `inventory_flows` | 库存流水：SKU、仓库、单据、变动数量、结存、方向、类型、操作人、时间 |
| `stock_sync_logs` | 店铺/SKU/仓库、同步方向、平台数量、本地数量、差异、状态、消息、时间 |

**F. 客户与财务（5 张）**

| 表 | 说明 |
|---|---|
| `customers` | 平台、店铺、买家昵称、外部账号、姓名、电话、分组、累计订单/金额、最近下单、备注 |
| `customer_groups` | 分组编码、名称、描述、排序、状态 |
| `financial_transactions` | 店铺、业务类型（订单收款、退款、平台扣费、结算入账）、关联单号、金额、方向、渠道、发生时间、备注 |
| `finance_reconciles` | 店铺、对账周期、订单金额、退款金额、平台佣金、优惠/运费调整、应收金额、差异、状态、确认时间 |
| `finance_settlements` | 结算单号、平台、店铺、周期、应付金额、扣款明细 JSON、结算状态、申请/到账时间、备注 |

**G. 集成、通知与系统参数（3 张）**

| 表 | 说明 |
|---|---|
| `sync_tasks` | 任务类型（order/product/inventory）、店铺、触发方式、状态、开始/结束时间、记录数、消息、操作者 |
| `audit_logs` | 操作人、动作、对象、对象 ID、详情 JSON、IP、时间（演示审计，不可删除） |
| `notifications` | 接收用户、类型、标题、内容、链接、已读状态、时间 |

`system_parameters` 如现有模块已有共享配置表则复用；否则 P2 再加。

### 3.2 三条数据硬约束

1. **库隔离**：EC 所有模型 `$connection = 'ec'`；禁止跨库 join、禁止通过默认连接查询 EC 表；其他系统模型不得引用 EC 表。
2. **金额与库存口径**：金额存 DECIMAL(18,4)，展示 2 位小数；库存以 `inventories` 为唯一结存表，所有出入库必须写 `inventory_flows`，订单占用走预留库存，发货后扣减可用库存。
3. **状态可追溯**：订单与售后状态变更必须写状态日志；同步结果必须写任务/日志表；审计日志只追加不修改。

### 3.3 状态机（演示版必须走通）

**订单状态**

`待支付 → 已付款 → 待发货 → 已拣货 → 已复核 → 已打包 → 已发货 → 已完成`

- 待支付可 `已关闭`；已付款后取消进入售后/异常流程。
- 履约状态与订单状态一致推进；发货必须填仓库、物流公司、运单号（演示可填模拟单号）。
- 异常标记不替代状态，仅记录库存不足、地址缺失、售后纠纷等附加问题。

**售后状态**

`已申请 → 待审核 → 已通过 → 处理中 → 已完成（退款到账 / 退货入库 / 换货发出）`；拒绝 → `已拒绝`；撤销 → `已关闭`。

**商品映射与发布状态**

`草稿 → 待审核 → 已上架 → 已下架`；发布失败记录失败原因与同步状态。

**同步任务状态**

`排队中 → 执行中 → 成功 / 失败`；演示版同步在请求内同步完成，排队中只作为初始展示状态。

---

## 第 4 章｜模块目录与命名空间

沿用 Shop 模块结构，不引入新的目录约定：

```
app/Modules/Ec/
├── Contracts/                # 平台适配器接口形状（本地模拟，不发真实 HTTP）
├── Database/
│   ├── Migrations/           # ec 连接专用迁移，deploy.sh 显式 --path 执行
│   ├── Seeders/              # DatabaseSeeder / RbacSeeder / DemoDataSeeder
│   └── Factories/
├── Enums/                    # 订单、售后、库存单据、同步状态等枚举
├── Exceptions/
├── Http/
│   ├── Controllers/          # Dashboard/Platform/Shop/Product/Order/Aftersale/Inventory/Customer/Finance/Report/Integration/Auth/Profile
│   ├── Middleware/            # 审计上下文、EC 权限适配（如需要）
│   └── Requests/
├── Models/
├── Observers/
├── Policies/
├── Providers/
│   └── EcServiceProvider.php  # 路由、视图命名空间、中间件别名、策略、观察者、服务单例
├── Resources/views/          # ec:: 命名空间：dashboard/platform/shop/product/order/aftersale/inventory/customer/finance/report/integration/auth/partials/layouts
├── Routes/web.php
├── Services/                  # OrderService/FulfillmentService/AftersaleService/InventoryService/SyncService/ReportService/AuditService 等
└── Support/                   # 单号生成、序列、状态映射等本地辅助类
```

资源目录：

```
public/assets/ec/
├── favicon.svg
├── css/ec.css
├── js/ec.js
├── js/report.js              # 报表图表原生封装（可选）
└── vendor/                    # Bootstrap 5 / Font Awesome / Chart.js 本地副本，与现有产品目录同口径
```

配置文件：`config/ec.php`，存放系统名称、货币、小数位、资源清单、库存预警阈值、单据前缀、演示开关；结构对齐 `config/shop.php`，不读取任何第三方平台密钥。

---

## 第 5 章｜岗位、角色、权限与演示账号

### 5.1 设计原则（对齐现有五系统定调）

1. **岗位与角色一一对应**：`positions.role_code` 唯一绑定一个 Spatie 角色；演示用户挂到岗位，角色由岗位派生，不允许脱离岗位单独勾选业务角色。这一口径对齐 ERP 的 `PositionRoleSeeder`、Shop 的“岗位绑定标准角色”和 MES 的岗位-角色种子。
2. **只管理本岗位职责相关界面**：菜单、页面、按钮按岗位权限收敛；非本岗职责的业务菜单不渲染，直接访问未授权路由返回 403/404。
3. **演示账号覆盖全部岗位场景**：每个岗位至少一个演示账号；账号登录后必须能进入本岗首个业务页面，不能建出“有账号无页面”的孤岛账号。
4. **不存在孤岛页面**：每个菜单/页面权限必须至少授权给一个岗位角色；每个岗位角色必须至少持有一个非共享业务页面。系统用种子清单、路由权限和 Feature 测试三重校验。
5. **共享域与业务域分离**：`shared.notification`、`shared.profile` 为全员共享；系统管理域只属于系统管理员；其余业务权限按岗位互斥或最小重叠授权。

### 5.2 权限清单（MVP 共 32 项）

| 权限码 | 名称 | 类型 | 覆盖页面 |
|---|---|---|---|
| `shared.notification` | 消息通知 | 共享菜单 | 通知中心（全员） |
| `shared.profile` | 个人资料 | 共享菜单 | 个人资料/头像/密码（全员） |
| `dashboard.view` | 岗位工作台 | 菜单 | EC-02 |
| `platform.view` | 平台档案查看 | 菜单 | EC-03、EC-04 |
| `platform.manage` | 平台档案维护 | 按钮 | EC-03、EC-04 |
| `shop.view` | 店铺档案查看 | 菜单 | EC-05、EC-07 |
| `shop.manage` | 店铺档案维护 | 按钮 | EC-06 |
| `credential.view` | 店铺凭证查看 | 菜单 | EC-08 |
| `credential.manage` | 店铺凭证维护/授权状态 | 按钮 | EC-08 |
| `product.view` | 商品查看 | 菜单 | EC-09、EC-11、EC-13 只读 |
| `product.master.manage` | 商品主数据维护 | 按钮 | EC-10、EC-12 |
| `product.listing.manage` | 店铺商品与映射维护 | 按钮 | EC-13（查看另需 `product.view`） |
| `product.publish` | 上架/下架与发布状态 | 按钮 | EC-13 |
| `order.view` | 订单查看 | 菜单 | EC-14、EC-15、EC-17 |
| `order.ship` | 履约发货操作 | 按钮 | EC-16 |
| `aftersale.view` | 售后查看 | 菜单 | EC-18 |
| `aftersale.process` | 售后处理 | 按钮 | EC-19 |
| `inventory.view` | 库存查看 | 菜单 | EC-20、EC-21、EC-23、EC-24 |
| `inventory.document.manage` | 库存单据处理 | 按钮 | EC-22 |
| `inventory.sync.view` | 库存同步日志查看 | 菜单 | EC-25 |
| `customer.view` | 客户查看 | 菜单 | EC-26 |
| `customer.manage` | 客户分组与资料维护 | 按钮 | EC-27 |
| `finance.view` | 财务台账查看 | 菜单 | EC-28、EC-29、EC-30 |
| `report.view` | 经营报表只读 | 菜单 | EC-31、EC-32、EC-33 |
| `integration.view` | 集成同步查看 | 菜单 | EC-34 |
| `integration.sync` | 触发本地同步 | 按钮 | EC-34 |
| `system.user.manage` | 用户管理 | 系统菜单 | 统一后台用户页 |
| `system.role.manage` | 角色权限管理 | 系统菜单 | 统一后台角色页 |
| `system.position.manage` | 岗位管理 | 系统菜单 | 统一后台岗位页 |
| `system.department.manage` | 部门管理 | 系统菜单 | 统一后台部门页 |
| `system.audit.view` | 审计日志只读 | 系统菜单 | 统一后台审计页 |
| `system.parameter.manage` | 参数与备份管理 | 系统菜单 | 统一后台参数/备份页 |

> 权限类型分 `menu`（侧栏可见）与 `button`（页面内操作）；菜单权限决定页面入口，按钮权限决定操作可见性。未列入清单的动作不开放给任何业务岗位。

### 5.3 岗位、角色与演示账号对应表（11 岗 / 11 账号基线）

基线为每个岗位一个演示账号；实现阶段若某岗位存在多个必须分别走查的操作场景，可在同一岗位角色下增加同岗账号，但不得为覆盖页面而新建无岗位角色或脱离岗位授权。

| 岗位编码 = 角色编码 | 岗位名称 | 所属部门 | 演示账号（密码 `123456`） | 职责边界与可达页面 |
|---|---|---|---|---|
| `system_admin` | 系统管理员 | 信息部 | `admin@ec.demo` | 只做用户、角色、岗位、部门、审计、参数与备份；不进入业务单据操作 |
| `operation_manager` | 运营主管 | 运营中心 | `manager@ec.demo` | 工作台、平台/店铺查看、商品与发布 oversight、订单查看、客户查看、报表、集成同步查看；不维护库存、不受理售后、不维护客户分组、不操作财务单据 |
| `shop_operator` | 店铺运营 | 店铺运营部 | `shopop@ec.demo` | 店铺档案、店铺商品与平台映射、上架状态、订单查看、客户查看；不改商品主数据、SKU 成本与客户分组 |
| `product_specialist` | 商品专员 | 商品部 | `product@ec.demo` | 品牌、分类、SPU、SKU、图片等商品主数据维护；查看商品报表；不处理订单、售后与店铺凭证 |
| `integration_specialist` | 平台接入专员 | 集成运营部 | `integration@ec.demo` | 平台档案、店铺凭证、授权状态、同步任务与日志、库存同步日志；不维护商品主数据、不处理订单与售后 |
| `customer_service` | 客服专员 | 客服部 | `service@ec.demo` | 订单查看、售后受理与处理、客户资料与分组维护；不改库存、不发货、不碰结算 |
| `warehouse_manager` | 仓储主管 | 仓储部 | `warehouse@ec.demo` | 库存台账、仓库、库存单据与流水、库存预警、库存同步日志；可查看订单履约上下文；不执行发货按钮以外的订单操作 |
| `fulfillment_clerk` | 履约专员 | 仓储部 | `fulfillment@ec.demo` | 订单履约发货、出库单据处理、库存查看；不维护商品、客户、财务与售后 |
| `finance_staff` | 财务专员 | 财务部 | `finance@ec.demo` | 财务流水、店铺对账、平台结算查看；查看订单与售后财务上下文；不编辑业务单据、不发货、不处理售后 |
| `data_analyst` | 数据分析员 | 数据分析部 | `analyst@ec.demo` | 工作台与三张经营报表；商品、订单、库存、客户、财务均为只读；无任何编辑、发货、处理、同步按钮 |
| `auditor` | 审计员 | 审计合规部 | `auditor@ec.demo` | 审计日志与操作记录只读；不进入业务菜单、不查看财务台账明细 |

### 5.4 页面 × 岗位覆盖矩阵

岗位代码：`SA` 系统管理员，`OM` 运营主管，`SO` 店铺运营，`PS` 商品专员，`IS` 平台接入，`CS` 客服，`WM` 仓储主管，`FC` 履约专员，`FN` 财务，`DA` 数据分析，`AU` 审计员。

| 页面 | 必备权限 | 可达岗位 |
|---|---|---|
| EC-01 登录页 | 公开 | 全部 |
| EC-02 工作台 | `dashboard.view` | OM、SO、PS、IS、CS、WM、FC、FN、DA |
| EC-03 平台列表 | `platform.view` | OM、IS |
| EC-04 平台详情 | `platform.view` | OM、IS |
| EC-05 店铺列表 | `shop.view` | OM、SO、IS |
| EC-06 店铺编辑 | `shop.manage` | OM、SO |
| EC-07 店铺详情 | `shop.view` | OM、SO、IS |
| EC-08 店铺凭证 | `credential.view` / `credential.manage` | IS |
| EC-09 商品列表 | `product.view` | OM、SO、PS、DA |
| EC-10 商品编辑 | `product.master.manage` | PS |
| EC-11 商品详情 | `product.view` | OM、SO、PS、DA |
| EC-12 SKU 管理 | `product.master.manage` | PS |
| EC-13 映射/上架记录 | `product.view` / `product.listing.manage` / `product.publish` | OM、SO、PS（只读）、IS（状态只读） |
| EC-14 订单列表 | `order.view` | OM、SO、CS、WM、FC、FN、DA |
| EC-15 订单详情 | `order.view` | OM、SO、CS、WM、FC、FN、DA |
| EC-16 履约发货 | `order.view` + `order.ship` | WM（ oversight 查看）、FC（操作发货） |
| EC-17 异常订单 | `order.view` | OM、SO、CS、WM、DA |
| EC-18 售后列表 | `aftersale.view` | CS、FN（退款/结算上下文只读） |
| EC-19 售后处理 | `aftersale.process` | CS |
| EC-20 库存列表 | `inventory.view` | WM、FC、DA |
| EC-21 库存单据 | `inventory.view` | WM、FC |
| EC-22 单据详情 | `inventory.document.manage` | WM、FC |
| EC-23 仓库列表 | `inventory.view` | WM |
| EC-24 库存预警 | `inventory.view` | WM、DA |
| EC-25 库存同步日志 | `inventory.sync.view` | IS、WM |
| EC-26 客户列表 | `customer.view` | OM、SO、CS、DA |
| EC-27 客户分组 | `customer.manage` | CS |
| EC-28 财务流水 | `finance.view` | FN |
| EC-29 店铺对账 | `finance.view` | FN |
| EC-30 平台结算 | `finance.view` | FN |
| EC-31 销售报表 | `report.view` | OM、DA |
| EC-32 商品与库存报表 | `report.view` | OM、PS、WM、DA |
| EC-33 售后与时效报表 | `report.view` | OM、CS、DA |
| EC-34 同步任务与日志 | `integration.view` / `integration.sync` | IS（操作）、OM（只读） |
| 系统用户/角色/岗位/部门 | `system.user.manage`、`system.role.manage`、`system.position.manage`、`system.department.manage` | SA |
| 审计日志 | `system.audit.view` | SA、AU |
| 参数与备份 | `system.parameter.manage` | SA |

### 5.5 孤岛校验与落地方式

- **菜单事实源**：EC 侧新增 `config/ec-navigation.php`（或在 `config/ec.php` 内设 `navigation` 节点），按岗位登记“菜单名称 → 路由 → 权限码”；侧栏只渲染当前岗位有权限且路由存在的菜单项，路由缺失时不输出死链接。
- **种子链路**：`RbacSeeder` 写权限与角色；`OrgDemoSeeder` 写部门、岗位和 `position → role` 映射；`DemoUserSeeder` 为每个岗位建一个账号并按岗位绑定角色；`PositionRoleSeeder` 兜底纠正漏绑角色，口径对齐 ERP。
- **自动化校验**：测试/巡检遍历三张清单——① 每个权限码至少出现在一个角色授权中；② 每个角色至少绑定一个非共享菜单权限；③ 每个业务路由的权限码至少被一个角色覆盖；不满足即报告“孤岛页面 / 孤岛角色 / 孤岛账号”。
- **演示走查**：走查脚本逐账号登录，断言：菜单数 ≥ 1、本岗首个业务页面 200、访问未授权业务路由为 403、退出后会话不串号。

---

## 第 6 章｜演示数据口径

### 6.1 公司与场景人设

- 演示主体：`云汇多店铺电商（演示）`，总部设在杭州，经营家居百货与小家电的多平台零售。
- 组织与权限基线：10 个部门、11 个岗位、11 个一一对应的角色、11 个演示账号、32 项权限；每个账号只走本岗职责页面。
- 平台（3 个）：演示平台 A（综合商城）、演示平台 B（综合商城）、演示平台 C（内容电商小店）；页面显示中性演示名，不出现真实平台 Logo 与商标。
- 店铺（5 家）：按 2 / 2 / 1 分布在三个平台，覆盖自营店、旗舰店、专营店三类演示口径。
- 仓库（2 个）：华东仓、华南仓。
- 商品：8 个分类、4 个品牌、40 个 SPU、100 个 SKU；每个 SKU 至少映射一家店铺。
- 订单：近 30 天 150 单，覆盖全部订单状态与 5 类异常；12 张售后单覆盖退款/退货/换货。
- 客户：60 个客户，4 个分组；财务流水 180 条、近 2 期店铺对账与平台结算。
- 同步日志：每家店铺至少一条订单、商品、库存同步记录，状态覆盖成功与一次失败演示。

### 6.2 种子拆分与幂等

- `DatabaseSeeder`：按顺序调用 `RbacSeeder` → `OrgDemoSeeder` → `DemoUserSeeder` → `DemoDataSeeder`。
- `RbacSeeder`：权限、角色、角色-权限绑定，`updateOrCreate` / `sync` 幂等重放；Guard 固定 `ec`，对齐 Shop 部署时必须补放 RbacSeeder 的做法。
- `OrgDemoSeeder`：部门、岗位、岗位-角色映射；`positions.role_code` 与角色编码一一对应，岗位漏绑角色时由兜底逻辑补齐并记录。
- `DemoUserSeeder`：为 11 个岗位各建一个演示账号，账号只挂岗位、角色从岗位派生；不允许直接给用户单独勾选业务角色。
- `DemoDataSeeder`：仅在商品表为空时灌入业务数据；订单号、SKU、平台单号使用固定前缀 + 序列，便于测试断言与重置。
- 演示数据重置口径与现有五系统一致：清库后 `migrate --seed` 或部署脚本 `demo` 模式补灌；每日复位基线备份需把 `ec.sqlite` 纳入基线副本。

### 6.3 与其他系统的隔离校验

- EC 用户、角色、部门、订单、库存表只存在于 `ec.sqlite`。
- 测试中断言：EC 登录态访问 `/erp/home`、`/shop/dashboard` 等必须落回对应系统登录页；其他系统登录态访问 `/ec/dashboard` 必须回到 `/ec/login`。
- EC 不读取 ERP/Shop/MES/HR/PM 任何表；报表只统计本库订单与库存。

---

## 第 7 章｜接入现有工程的改造点清单（实现阶段按此执行）

> 本章是规划接线清单，不包含实现代码；新增系统必须全部经过这些单点配置，禁止在业务代码里硬编码产品信息。

| # | 位置 | 改动内容 |
|---|---|---|
| 1 | `config/products.php` | 新增 `ec` 产品记录：code、label、short、tagline、description、features、演示账号、suited、company、order=6、enabled、route_prefix、name_prefix、view_ns、connection、guard、assets、theme、module_path、provider、database |
| 2 | `config/auth.php` | 新增 Guard `ec`、Provider `ec_users`（模型 `App\Modules\Ec\Models\User`）、密码 broker `ec_users` |
| 3 | `config/database.php` | 新增 `ec` SQLite 连接，库文件 `database/ec.sqlite`，env `EC_DB_DATABASE` |
| 4 | `bootstrap/providers.php` | 注册 `EcServiceProvider`，顺序排在 Core 之后、与其他产品并列 |
| 5 | `app/Support/System/SystemConsole.php` | `PRODUCTS` 增加 `ec`：标签、简称、图标、`/ec/admin`、登录入口、审计日志/同步日志/数据备份等附加链接；补充 EC 用户/部门/岗位/角色列名适配 |
| 6 | `routes/web.php` | 统一后台 `$skip` 增加 `ec` 规则；若 EC 自建用户/角色页则跳过对应统一后台页面，否则复用统一后台 |
| 7 | `config/ec.php` | 系统名、货币、资源清单、库存阈值、单号前缀、演示同步开关 |
| 8 | `.env.example` | 增加 `EC_DB_DATABASE=ec.sqlite`；本地 `.env` 与生产 `.env` 同步 |
| 9 | `app/Modules/Ec/` | 按第 4 章目录新建模块骨架、迁移、种子、模型、服务、控制器、视图、路由、Provider |
| 10 | `public/assets/ec/` | 本地 Bootstrap / Font Awesome / Chart.js 副本、EC 专属 CSS/JS、favicon |
| 11 | `resources/views/portal/home.blade.php` | 将“五套系统”等硬编码文案改为按产品数量渲染；预留席位公式改为 `count($products)` 口径；首页产品列表自动包含 EC |
| 12 | `deploy/deploy.sh` | `PRODUCTS` 增加 `ec`，`TITLE` 映射 `Ec`；迁移路径 `app/Modules/Ec/Database/Migrations`；补放 Ec RbacSeeder；`demo` 模式条件补灌 Ec DemoDataSeeder；六库权限口径覆盖 `ec.sqlite` |
| 13 | `tools/smoke-online.ps1` | 增加门户首页 EC 标题命中、`/ec/` 与 `/ec/login` 检查 |
| 14 | `tools/check-walkthrough.ps1` | 增加 EC 走查：`admin@ec.demo` 主链路，以及 11 个岗位账号逐账号登录、菜单非空、本岗首个业务页面 200、未授权路由 403 的覆盖检查 |
| 15 | `tools/check-http.ps1` | 404 品牌位增加 EC 品牌词；路由抽样纳入 EC 真实业务路由；Guard 交叉隔离增加 EC 用例 |
| 16 | 测试 | 新增 `Tests\Feature\Ec\`：登录、看板 200、权限 403、岗位-角色映射、页面×岗位覆盖矩阵、孤岛角色/页面/账号校验、Guard 交叉、订单状态流转、库存扣减、种子幂等 |
| 17 | 文档 | 更新 README/规划书索引、任务清单、部署说明；本规划书作为 EC 实现基线 |

---

## 第 8 章｜演示主链路（客户 5 分钟走查脚本）

1. 门户首页看到第六张 EC 卡片，进入 `/ec/preview`：看到定位、能力清单、演示账号与登录入口。
2. 以 `admin@ec.demo / 123456` 登录，进入工作台：KPI、近 7 日销售、待发货与售后待办、库存预警一目了然。
3. 进入 **店铺列表**：查看三个平台下五家店铺的授权状态、最近同步时间与经营概况。
4. 进入 **商品列表 → 商品详情**：查看 SPU、SKU、图片与平台 SKU 映射、上架记录。
5. 进入 **订单列表 → 订单详情**：查看明细、地址、支付与状态时间线；执行履约发货，填写模拟仓库、物流与运单号。
6. 打开 **售后详情**：浏览一张售后单从申请到完成的处理过程。
7. 进入 **库存列表 / 库存预警 / 同步日志**：查看 SKU 可用与预留、库存单据流水、本地模拟同步结果。
8. 进入 **财务对账与结算**：查看店铺周期对账、差异与平台结算台账。
9. 打开 **销售/商品/售后报表**：按平台、店铺、SKU 查看排行与趋势。
10. 退出登录；换 `analyst@ec.demo` 登录，验证只读菜单与无权限操作 403。

---

## 第 9 章｜里程碑与工作量建议

### Sprint 1（P0：可登录、可走通骨架）

- 模块骨架、配置接线、Provider、Guard、连接、Spatie 权限、11 个岗位-角色对应关系与 11 个演示账号；菜单事实源与孤岛页面校验同步落地。
- 工作台、平台/店铺档案、商品 SPU/SKU/品牌/分类/图片、基础订单列表与详情。
- 本地演示种子、门户第六张卡片、预览页、登录与退出、统一后台适配。
- 部署脚本、迁移/种子、冒烟与走查脚本纳入 EC；Feature 测试通过。

### Sprint 1.5（P1：核心业务闭环）

- 履约发货、订单状态日志、异常订单、售后主流程。
- 仓库、库存、单据、流水、预留、预警、库存同步日志。
- 客户与分组、财务流水、对账、结算台账。
- 销售、商品库存、售后时效三张核心报表。

### Sprint 2（P2：完善演示完整度）

- 平台映射与上架记录完善、同步任务中心与失败演示。
- 营销促销/优惠券静态演示位、通知与审计完善、Excel 导出（如复用现有 Excel 包成本可控）。
- 报表筛选与导出、空状态/移动端细节、权限菜单收口、文档与部署复查。

### 可选后续（不进入演示站承诺）

- 平台适配器接口与单元测试契约、Sanctum API 预览、Webhook 模拟接收。
- 审批流、定价任务、多币种汇率、采购补货、批次/库位、包裹打包台、真实物流轨迹。
- 数据备份还原、队列异步化、多租户与数据范围。

### 验收度量（建议目标）

- 页面：MVP 34 页，主要页面 200；P0 至少 12 页可走通。
- 数据表：MVP 约 38 张；P0 落地身份权限 + 平台店铺 + 商品 + 订单所需子集。
- 路由：约 48 条；P0 约 20 条。
- 测试：登录/权限/隔离/岗位角色映射/页面覆盖矩阵/状态机/库存/种子幂等至少 14 个 Feature 用例。
- 离线：页面 0 个公网 CDN 请求；图表与控件全部本地资源。

---

## 第 10 章｜验收标准（EC 编号）

- **EC-01 门户接入**：首页出现第六张 EC 卡片；`/ec/preview` 200，标题、适合谁、登录入口完整；`enabled=false` 时卡片与预览/业务路由自动 404。
- **EC-02 库隔离**：`ec.sqlite` 独立存在；所有 EC 模型走 `ec` 连接；测试与代码评审确认无跨库 join。
- **EC-03 登录隔离**：EC 登录态不能进入其他五个系统后台；其他系统登录态不能进入 EC 后台；退出 EC 只清除 EC 会话。
- **EC-04 权限隔离**：Spatie 角色权限 `guard_name=ec`；用户挂岗位、角色由岗位派生；只读角色访问管理动作返回 403；菜单按岗位权限收敛。
- **EC-05 离线一致**：CSS/JS/字体/图表库全部来自 `public/assets/ec` 或 `public/assets/shared`；无 CDN、无未构建 Vite 依赖。
- **EC-06 样式一致**：布局、侧栏、顶栏、表格、表单、按钮、分页、空状态与现有五系统同一套外壳；主题色通过 CSS 变量生效；移动端抽屉与表格滚动可用。
- **EC-07 主链路可走通**：第 8 章 10 步在演示数据上无报错；订单可付款待发货 → 发货 → 完成；售后可流转；库存预留与扣减一致。
- **EC-08 种子幂等**：重复执行 RbacSeeder/OrgDemoSeeder/DemoUserSeeder/DemoDataSeeder 不产生重复角色、权限、岗位-角色映射、用户绑定或业务唯一键冲突；空库与已有库两种部署路径都通过。
- **EC-09 部署一致**：`deploy.sh` 纳入 EC；迁移、种子、缓存重建、目录属主与 SQLite 权限、FPM/Nginx 重载在服务器一次跑通；线上 `/ec/` 与看板 200。
- **EC-10 冒烟全绿**：门户、预览、登录、看板、订单/商品/库存核心页面、404 品牌位、Guard 交叉隔离在 `check-http` 与 `check-walkthrough` 中通过。
- **EC-11 无外部依赖**：演示同步与平台适配返回本地模拟数据；代码与配置中不出现真实平台密钥、真实 OAuth 地址或公网请求。
- **EC-12 可维护性**：产品名称、主题色、连接、Guard、资产路径只在 `config/products.php` 与 `config/ec.php` 配置；业务代码不硬编码这些信息。
- **EC-13 岗位-角色一一对应**：`positions.code` 与角色编码相同，`positions.role_code` 唯一绑定一个角色；种子与测试断言不存在无角色岗位、无岗位角色或脱离岗位的用户角色绑定。
- **EC-14 无孤岛页面**：每个业务页面/权限码至少授权给一个岗位角色；每个岗位角色至少持有一个非共享菜单页面；自动化校验覆盖路由权限清单、角色授权矩阵和菜单配置，未覆盖项必须在报告中列出且不得进入演示站。
- **EC-15 演示账号全覆盖**：11 个演示账号分别覆盖 11 个岗位；逐账号登录后菜单数 ≥ 1、本岗首个业务页面返回 200、未授权业务路由返回 403；不得存在有账号无页面或有页面无账号可走查的情况。

---

## 附 A｜参考目录功能到演示版的映射对照

| 参考目录模块 | 参考目录代表模型/控制器 | EC 演示版落点 | 备注 |
|---|---|---|---|
| 店铺接入与授权 | `Shop`、`ShopCredential`、`PlatformAccount`、`AuthorizationStatus` | `shops`、`shop_credentials`、平台授权状态字段 | 不接真实 OAuth/Token 刷新 |
| 平台能力与状态映射 | `PlatformCapability`、`PlatformStatusMapping` | `platforms.capabilities` JSON、订单状态映射枚举 | 映射规则内置本地配置 |
| 商品中心 | `Product`、`ProductSku`、`Brand`、`ProductCategory`、`ProductImage`、`ProductAttribute` | 品牌、分类、SPU、SKU、图片；属性并入 SKU 规格 JSON | 属性表与版本表 P2 |
| 平台商品映射 | `PlatformSku`、`PlatformProduct`、`GoodsPublishRecord` | `platform_sku_mappings`、上架记录字段 | 上架/下架状态本地演示 |
| 订单中心 | `PlatformOrder`、`OrderItem`、`OrderAddress`、`OrderPayment`、`OrderStatusLog` | 订单、明细、地址、支付、状态日志 | 订单快照 JSON 演示原始平台数据 |
| 履约仓储 | `FulfillmentOrder`、`FulfillmentItem`、`Package`、`Pick/Check/Pack/ShipTask` | `fulfillment_orders` 合并状态与操作记录 | 不拆任务工作台、不跑队列 |
| 售后 | `OrderAfterSale`、`AfterSaleItem`、退款/退货/换货/验货/收货控制器 | `after_sales` 单表流程 | 不接真实退款与物流 |
| 库存 | `Inventory`、`InventoryDocument`、`InventoryFlow`、`InventoryReservation`、`InventoryBatch`、`Warehouse`、`WarehouseLocation` | 库存、单据、流水、预留、仓库、预警、同步日志 | 批次、库位 P2 |
| 营销 | `Promotion`、`Coupon`、`CouponUsage`、`PriceRule` | P2 静态演示位 | 不做规则引擎与定价审批 |
| 财务 | `FinancialTransaction`、`FinanceReconcile`、`FinanceSettle`、`RefundRecord` | 流水、对账、结算；退款并入售后 | 多币种/汇率/税务排除 |
| 客户 | `Customer`、`CustomerGroup`、`CustomerTag`、`ChatMessage` | 客户、分组 | 标签与 IM 排除 |
| 报表 | 销售、商品、库存、售后、时效、店铺分析等控制器 | 5 张合并报表页 | 指标口径在 ReportService 内固化 |
| 集成 | `SyncTask`、`SyncTaskLog`、`StockSyncLog`、`PlatformApiLog`、`WebhookEventLog`、`IntegrationInbox/Outbox` | 同步任务、业务同步日志；API/Webhook 日志预留 | 不接收真实 Webhook |
| 系统与安全 | 用户/角色/部门、审计、登录日志、IP 白名单、MFA、特性开关、参数、通知模板 | 用户/角色/部门/岗位、审计、通知、参数；安全增强排除 | 复用统一后台与现有审计口径 |
| 多租户 | `Tenant`、`UserDataScope`、`BelongsToTenant` | 不引入 | 演示站每系统单租户 |
| 开放接口 | Sanctum API、OAuth 回调、Webhook 路由 | 不提供演示 API | 后续可选 P3 |

## 附 B｜实现阶段禁止事项

1. 禁止为 EC 新建第二个数据库连接或复用其他系统连接。
2. 禁止在 EC 模型、服务、视图中直接读写 ERP/PM/Shop/MES/HR 表。
3. 禁止引入 Filament、Tailwind、Horizon、Supervisor、Sanctum 业务路由、外部 SaaS SDK。
4. 禁止页面硬编码 EC 中文标题、主题色、路由前缀、资产路径；一律走产品配置。
5. 禁止在演示库保存真实平台密钥；凭证字段只存演示占位与脱敏展示。
6. 禁止跳过 Spatie Guard 隔离：角色/权限必须绑定 `ec` Guard。
7. 禁止把 EC 业务迁移挂到默认连接；部署必须按产品连接显式执行迁移。
8. 禁止提交 `public/build`、node_modules、真实 `.env`、平台凭证或个人密钥到仓库。
