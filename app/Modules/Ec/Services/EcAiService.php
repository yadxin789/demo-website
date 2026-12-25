<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use App\Modules\Ec\Models\User;
use App\Modules\Ec\Support\EcWorkspace;
use Illuminate\Support\Facades\DB;

/**
 * EC 本地 AI 助手（演示口径）：
 * 按当前账号的岗位权限，用本地演示数据汇总回答；不调用外部大模型、不联网。
 */
class EcAiService
{
    private \Illuminate\Database\Connection $db;

    public function __construct()
    {
        $this->db = DB::connection('ec');
    }

    private function scoped(string $table)
    {
        return TenantContext::scopeQuery($this->db->table($table), $table);
    }

    /** @return array<int, string> */
    public function suggestions(User $user): array
    {
        $role = EcWorkspace::role($user);

        return match ($role) {
            'system_admin' => ['当前有哪些岗位和账号？', '最近的操作审计情况', '系统里有多少角色？'],
            'operation_manager' => ['今天的订单和 GMV 怎么样？', '哪些店铺订单最多？', '有哪些异常订单？'],
            'shop_operator' => ['我的店铺待发货多少单？', '哪些商品在售？', '待处理售后有多少？'],
            'product_specialist' => ['商品和 SKU 有多少？', '哪些 SKU 库存预警？', '平台映射覆盖情况'],
            'integration_specialist' => ['店铺授权有没有临期？', '同步任务执行情况', '接入了几家平台？'],
            'customer_service' => ['待处理售后有多少？', '售后类型分布', 'VIP 客户有多少？'],
            'warehouse_manager' => ['哪些 SKU 库存预警？', '各仓库存分布', '在途库存有多少？'],
            'fulfillment_clerk' => ['还有多少待发货订单？', '今天发了多少单？', '履约单状态分布'],
            'finance_staff' => ['待结算金额有多少？', '对账有差异吗？', '近 7 日回款情况'],
            'data_analyst' => ['整体 GMV 和订单量', '各店铺 GMV 对比', '客单价是多少？'],
            'auditor' => ['最近 7 天有哪些操作？', '审计记录总量', '哪些账号最近登录过？'],
            default => ['我这个岗位能看什么？', '当前待办有哪些？'],
        };
    }

    public function answer(User $user, string $question): string
    {
        $q = trim($question);
        $roleLabel = EcWorkspace::label(EcWorkspace::role($user));
        $can = fn (string $permission): bool => $user->hasEcPermission($permission);

        if ($q === '') {
            return '请先输入问题，我会按「' . $roleLabel . '」的数据范围回答。';
        }

        $deny = fn (string $scope): string => '「' . $scope . '」不在当前岗位（' . $roleLabel . '）的数据范围内，'
            . '岗位隔离已开启，请联系管理员或切换到对应岗位账号查看。';

        // 售后
        if ($this->hit($q, ['售后', '退款', '退货', '换货', '客服'])) {
            if (! $can('aftersale.view')) {
                return $deny('售后数据');
            }
            $pending = $this->scoped('after_sales')->whereIn('status', ['applied', 'approved'])->count();
            $total = $this->scoped('after_sales')->count();
            $types = $this->scoped('after_sales')->select('type', DB::raw('count(*) c'))->groupBy('type')->pluck('c', 'type');

            return "售后概览：\n"
                . '· 售后单合计 ' . $total . " 单，待处理 {$pending} 单\n"
                . '· 退款 ' . (int) ($types['refund'] ?? 0) . ' 单，退货 ' . (int) ($types['return'] ?? 0)
                . ' 单，换货 ' . (int) ($types['exchange'] ?? 0) . " 单\n"
                . '建议优先处理「已申请 / 已同意」状态的售后单。';
        }

        // 库存
        if ($this->hit($q, ['库存', '仓库', '预警', '缺货', '在途'])) {
            if (! $can('inventory.view')) {
                return $deny('库存数据');
            }
            $warning = $this->db->table('inventories')->whereColumn('available_qty', '<', 'safety_min')->count();
            $available = (int) $this->db->table('inventories')->sum('available_qty');
            $transit = (int) $this->db->table('inventories')->sum('in_transit_qty');
            $warehouses = $this->db->table('inventories')
                ->join('warehouses', 'warehouses.id', '=', 'inventories.warehouse_id')
                ->select('warehouses.name', DB::raw('sum(inventories.available_qty) total'))
                ->groupBy('warehouses.id', 'warehouses.name')->get();
            $lines = $warehouses->map(fn ($w) => '· ' . $w->name . '：可用 ' . (int) $w->total . ' 件')->implode("\n");

            return "库存概览：\n"
                . "· 可用库存 {$available} 件，在途 {$transit} 件\n"
                . "· 低于安全库存的 SKU 共 {$warning} 个\n"
                . $lines;
        }

        // 财务 / 结算
        if ($this->hit($q, ['财务', '结算', '对账', '回款', '应收'])) {
            if (! $can('finance.view')) {
                return $deny('财务数据');
            }
            $pending = (float) $this->scoped('settlements')->where('status', 'pending')->sum('payable_amount');
            $diff = $this->scoped('reconciles')->where('difference', '!=', 0)->count();
            $pendingCount = $this->scoped('settlements')->where('status', 'pending')->count();

            return "财务概览：\n"
                . '· 待结算 ' . $pendingCount . ' 笔，合计 ¥' . number_format($pending, 2) . "\n"
                . '· 对账差异单 ' . $diff . " 单\n"
                . '· 财务流水 ' . $this->scoped('financial_transactions')->count() . ' 笔';
        }

        // 商品
        if ($this->hit($q, ['商品', 'sku', 'spu', '上架', '映射', '分类'])) {
            if (! $can('product.view')) {
                return $deny('商品数据');
            }
            $spu = $this->db->table('products')->count();
            $sku = $this->db->table('product_skus')->count();
            $listed = $this->db->table('products')->where('status', 'listed')->count();
            $mapped = (int) $this->db->table('platform_sku_mappings')->distinct()->count('sku_id');

            return "商品概览：\n"
                . "· SPU {$spu} 个，在售 {$listed} 个\n"
                . "· SKU {$sku} 个，已完成平台映射 {$mapped} 个\n"
                . '· 库存预警 SKU ' . $this->db->table('inventories')->whereColumn('available_qty', '<', 'safety_min')->count() . ' 个';
        }

        // 同步 / 授权
        if ($this->hit($q, ['同步', '授权', '平台', '接入', '凭证'])) {
            if (! $can('integration.view') && ! $can('platform.view')) {
                return $deny('平台与同步数据');
            }
            $shops = $this->db->table('shops')->count();
            $expiring = $this->db->table('shops')->whereIn('auth_status', ['expiring', 'expired'])->count();
            $failed = $this->db->table('sync_tasks')->where('status', 'failed')->count();

            return "平台接入概览：\n"
                . '· 接入平台 ' . $this->db->table('platforms')->count() . " 家，店铺 {$shops} 家\n"
                . "· 授权临期 / 过期 {$expiring} 家\n"
                . "· 同步失败任务 {$failed} 个（演示数据均为成功）";
        }

        // 客户
        if ($this->hit($q, ['客户', '会员', '复购'])) {
            if (! $can('customer.view')) {
                return $deny('客户数据');
            }

            return "客户概览：\n"
                . '· 客户总数 ' . $this->db->table('customers')->count() . " 人\n"
                . '· 累计成交 ¥' . number_format((float) $this->db->table('customers')->sum('total_amount'), 2) . "\n"
                . '· 客户分组 ' . $this->db->table('customer_groups')->count() . ' 个';
        }

        // 订单 / 履约
        if ($this->hit($q, ['订单', '发货', '履约', 'gmv', '销售'])) {
            if (! $can('order.view')) {
                return $deny('订单数据');
            }
            $total = $this->db->table('platform_orders')->count();
            $pending = $this->db->table('platform_orders')->where('order_status', 'paid')->count();
            $gmv = (float) $this->db->table('platform_orders')->where('payment_status', 'paid')->sum('paid_amount');
            $exception = $this->db->table('platform_orders')->where('exception_flag', 1)->count();

            return "订单概览：\n"
                . "· 订单 {$total} 单，已付 GMV ¥" . number_format($gmv, 2) . "\n"
                . "· 待发货 {$pending} 单，异常订单 {$exception} 单\n"
                . '· 履约单 ' . $this->db->table('fulfillment_orders')->count() . ' 个';
        }

        // 组织与审计
        if ($this->hit($q, ['用户', '账号', '岗位', '角色', '审计', '权限', '登录'])) {
            if (! $can('system.audit.view') && ! $can('system.user.manage') && ! $can('system.role.manage')) {
                return $deny('组织与审计数据');
            }

            return "组织与审计概览：\n"
                . '· 账号 ' . $this->db->table('users')->count() . ' 个，岗位 ' . $this->db->table('positions')->count() . ' 个'
                . '，角色 ' . $this->db->table('spatie_roles')->where('guard_name', 'ec')->count() . " 个\n"
                . '· 审计记录 ' . $this->db->table('audit_logs')->count() . " 条\n"
                . '· 近 7 日登录账号 ' . $this->db->table('users')->where('last_login_at', '>=', now()->subDays(7))->count() . ' 个';
        }

        // 默认：给岗位范围说明
        $permissions = [
            'dashboard.view' => '仪表盘', 'order.view' => '订单', 'aftersale.view' => '售后',
            'inventory.view' => '库存', 'product.view' => '商品', 'customer.view' => '客户',
            'finance.view' => '财务', 'report.view' => '报表', 'integration.view' => '集成同步',
            'system.audit.view' => '审计', 'system.user.manage' => '用户管理',
        ];
        $visible = collect($permissions)->filter(fn ($label, $perm) => $can($perm))->values()->implode('、');

        return '我是 EC 本地 AI 助手（演示版），当前按「' . $roleLabel . '」岗位回答。' . "\n"
            . '· 您可查询的数据范围：' . ($visible !== '' ? $visible : '暂未分配业务模块') . "\n"
            . '· 可以试着问：订单和 GMV、库存预警、售后待处理、店铺授权、对账结算等。' . "\n"
            . '· 跨岗位的问题会被拒绝，以保证岗位之间的数据隔离。';
    }

    private function hit(string $question, array $keywords): bool
    {
        $haystack = mb_strtolower($question);

        foreach ($keywords as $keyword) {
            if (mb_strpos($haystack, mb_strtolower($keyword)) !== false) {
                return true;
            }
        }

        return false;
    }
}
