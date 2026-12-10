# EC 多平台多店铺统一管理演示系统｜详细任务清单与执行记录

> 基线：`docs/EC-产品规划书.md`
> 执行原则：Laravel 12 + PHP 8.3 + SQLite `ec.sqlite` + Guard `ec` + Spatie Permission + Blade/Bootstrap 5 离线资源；不引入 Filament、Tailwind/Vite 业务构建、Horizon、真实平台 OAuth/Webhook、多租户与审批流。
> 状态：✅ 完成 / 🟨 进行中 / ⬜ 未开始 / ⏭️ 延后到可选后续。

## P0｜配置接线与模块骨架

- ✅ T01 阅读规划书、现有五系统配置、MES/Shop 种子与部署脚本，确认对齐口径。
- ✅ T02 编写本任务清单，按 P0/P1/P2/P3 拆分可验收任务。
- ✅ T03 在 `config/products.php` 增加 `ec`：展示名、标语、特性、演示账号、主题色、连接、Guard、资产、Provider、数据库、排序。
- ✅ T04 在 `config/auth.php` 增加 Guard `ec`、Provider `ec_users`、密码 broker `ec_users`。
- ✅ T05 在 `config/database.php` 增加 `ec` SQLite 连接与 WAL/busy timeout/NORMAL 参数。
- ✅ T06 新增 `config/ec.php`：系统名、货币、小数位、资源清单、库存阈值、单号前缀、演示同步开关。
- ✅ T07 在 `bootstrap/providers.php` 注册 `EcServiceProvider`。
- ✅ T08 创建 `app/Modules/Ec` 目录骨架：Providers、Routes、Http、Models、Database、Services、Resources、Support。
- ✅ T09 创建 `EcServiceProvider`：enabled 校验、路由、视图命名空间、权限中间件别名、Bootstrap 分页。
- ✅ T10 在 `app/Support/System/SystemConsole.php` 增加 EC 静态适配信息；统一后台复用现有账号/部门/岗位/角色/审计页面。
- ✅ T11 更新 `.env.example` 与本地 `.env` 的 `EC_DB_DATABASE=ec.sqlite`。

## P1｜数据模型、权限岗位与种子

- ✅ T12 创建 EC 系统表迁移：`users`、`departments`、`positions`、站内通知、审计日志。
- ✅ T13 创建 Spatie 权限五表迁移：`permissions`、`spatie_roles`、`model_has_permissions`、`model_has_roles`、`role_has_permissions`，Guard 固定 `ec`。
- ✅ T14 创建业务表迁移：平台、店铺、凭证、品牌、分类、SPU、SKU、图片、平台映射、同步游标、订单、明细、地址、支付、状态日志、履约、售后、仓库、库存、库存单据/流水/预留、库存同步日志、客户、分组、财务流水、对账、结算、同步任务。
- ✅ T15 实现 `User`、`Department`、`Position` 模型；用户挂岗位，角色由岗位派生。
- ✅ T16 实现 `PermissionSeeder`：规划书 32 项权限，Guard `ec`。
- ✅ T17 实现 `RoleSeeder`：11 个岗位角色与规划书矩阵一致，幂等 `syncPermissions`。
- ✅ T18 实现 `OrgDemoSeeder`：10 个部门、11 个岗位，`code = role_code` 一一对应。
- ✅ T19 实现 `DemoUserSeeder`：11 个演示账号，密码 `123456`，只按岗位绑定角色。
- ✅ T20 实现 `DemoDataSeeder`：平台/店铺/凭证/仓库/品牌/分类/商品/SKU/映射/订单/售后/库存/客户/财务/报表/同步演示数据；仅在业务表为空时灌入。
- ✅ T21 实现 `DatabaseSeeder` 编排：Permission → Role → Org → DemoUser → DemoData。
- ✅ T22 种子幂等校验：重复执行不产生重复角色、权限、岗位-角色映射、用户绑定或业务唯一键冲突。

## P2｜控制器、路由、视图与本地资源

- ✅ T23 实现独立登录/退出：邮箱或用户名、停用账号提示、只清 EC Guard 会话。
- ✅ T24 实现工作台：订单、GMV、待发货、售后待处理、库存预警、近 7 日销售与同步状态。
- ✅ T25 实现平台与店铺页面：列表、详情、店铺编辑、凭证脱敏、授权状态、最近同步。
- ✅ T26 实现商品中心：SPU/SKU 列表、详情、主数据编辑、平台映射/上架记录只读与发布状态。
- ✅ T27 实现订单中心：统一列表、详情、异常订单、支付/状态时间线、履约发货操作与操作人记录。
- ✅ T28 实现售后中心：售后列表、详情、通过/拒绝、退款/退货/换货演示状态流转。
- ✅ T29 实现库存仓储：库存列表、单据列表/详情、仓库、预警、库存同步日志。
- ✅ T30 实现客户与财务：客户列表、分组维护入口、财务流水、店铺对账、平台结算台账。
- ✅ T31 实现经营报表：销售、商品库存、售后时效三张报表，使用本地表格与 CSS 条形图。
- ✅ T32 实现集成同步：本地模拟同步任务、日志、触发动作；不访问外部平台。
- ✅ T33 实现个人资料、通知中心与审计只读入口；系统管理复用统一后台。
- ✅ T34 实现 EC 布局外壳：侧栏按权限收敛、顶栏用户菜单、主题色 CSS 变量、空状态、移动端抽屉与表格滚动。
- ✅ T35 新增 `public/assets/ec`：favicon、EC CSS/JS、本地 Bootstrap/Font Awesome/Chart.js 离线副本，无公网 CDN。
- ✅ T36 路由与权限矩阵对齐：EC-01 至 EC-34 每个页面至少一个岗位可达；未授权路由重定向工作台并记录岗位边界提示。

## P3｜测试、验收、提交与部署

- ✅ T37 新增 Feature 测试：登录、看板 200、权限 403/重定向、Guard 交叉隔离、岗位-角色映射、页面×岗位覆盖矩阵、孤岛角色/页面/账号校验、种子幂等。
- ✅ T38 本地迁移 `ec.sqlite` 并跑通种子；检查无跨库 join、无默认连接依赖。
- ✅ T39 更新 `deploy/deploy.sh`：`PRODUCTS` 增加 `ec`、`TITLE` 映射、EC 迁移路径、权限/岗位/账号兜底重放、demo 模式补灌 EC DemoData、EC SQLite 权限与健康检查登录页。
- ✅ T40 更新门户/冒烟/走查脚本：EC 卡片、`/ec/preview`、岗位账号登录与首屏 200、未授权重定向、复位/备份/基线脚本纳入 EC。
- ✅ T41 本地验证：`php artisan test` 7 个用例全部通过；`demo:role:audit` 六产品账号均有角色；EC 登录、工作台、业务路由与 Guard 隔离通过 HTTP 冒烟。
- ✅ T42 只暂存 EC 相关变更，提交到 `main` 并推送远程；主提交 `5859fa2`，离线资源路径修复提交 `a9baa06`。
- ✅ T43 已部署到服务器 `/var/www/demo-website`；线上门户 6 卡片、`/ec/`、`/ec/login`、岗位账号登录后的 `/ec/dashboard`、EC 离线 CSS/JS/Font Awesome 均返回 200；服务器 `demo:role:audit` 六产品账号均绑定有效角色。

## 验收红线

1. EC 用户、角色、岗位、订单、库存、财务表只存在于 `ec.sqlite`。
2. EC Guard 与其他系统登录态隔离；退出 EC 不影响其他系统会话。
3. 岗位编码与角色编码相同；用户不脱离岗位单独绑定业务角色。
4. 每个业务页面/权限至少授权一个岗位角色；每个岗位角色至少有一个非共享页面。
5. 11 个演示账号分别覆盖 11 个岗位，登录后菜单非空、本岗首屏 200、未授权动作被重定向或 403。
6. 页面资源全部离线；不出现真实平台密钥、真实 OAuth 地址或公网请求。

## 本地验证记录

- 本地测试命令：`php artisan test`；结果：9 passed，149 assertions。
- 本地与服务器角色巡检：`php artisan demo:role:audit`，六产品启用账号均绑定有效角色。
- 服务器部署自检：六产品 SQLite 可读，EC 40 张表，路由总数 1367，`/` 与六个登录页均 200。
- 线上验收：门户命中“多平台电商统一管理”；`/ec/`、`/ec/login`、`/ec/dashboard`、Bootstrap/Font Awesome/EC CSS/JS 资源均 200；运营主管落工作台，系统管理员与审计员落统一后台，均无重定向循环。
- 修复记录：生产默认数据库连接为 `erp`，Spatie 角色/权限关系若跟随默认连接会误读 ERP 库；EC 权限校验已改为直查 `ec` 连接的角色、权限与关联表，并补充默认连接为 `erp` 时的回归测试。
- 说明：HTTP 冒烟中 MES 登录落点、部分历史 404 品牌命中为既有脚本/基线口径问题；本次 EC 登录、工作台、订单、客户、财务、报表、集成与 Guard 隔离链路通过。
