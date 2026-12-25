<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 岗位仪表盘数据：每个岗位只看本岗位业务域的统计卡片与图表。
 *
 * 所有口径都取自 ec.sqlite 本地演示数据，不访问外部平台。
 */
class EcDashboardService
{
    private \Illuminate\Database\Connection $db;

    public function __construct()
    {
        $this->db = DB::connection('ec');
    }

    /** @return array{cards: array, charts: array} */
    public function build(string $role): array
    {
        return match ($role) {
            'system_admin' => $this->systemAdmin(),
            'operation_manager' => $this->operationManager(),
            'shop_operator' => $this->shopOperator(),
            'product_specialist' => $this->productSpecialist(),
            'integration_specialist' => $this->integrationSpecialist(),
            'customer_service' => $this->customerService(),
            'warehouse_manager' => $this->warehouseManager(),
            'fulfillment_clerk' => $this->fulfillmentClerk(),
            'finance_staff' => $this->financeStaff(),
            'data_analyst' => $this->dataAnalyst(),
            'auditor' => $this->auditor(),
            default => $this->shopOperator(),
        };
    }

    private function systemAdmin(): array
    {
        return [
            'cards' => [
                $this->card('系统用户', $this->num($this->db->table('users')->count()), 'fa-users', 'primary'),
                $this->card('岗位', $this->num($this->db->table('positions')->count()), 'fa-id-badge', 'info'),
                $this->card('角色', $this->num($this->db->table('spatie_roles')->where('guard_name', 'ec')->count()), 'fa-user-shield', 'success'),
                $this->card('审计记录', $this->num($this->db->table('audit_logs')->count()), 'fa-clipboard-list', 'secondary'),
            ],
            'charts' => [
                $this->chart('各岗位账号分布', 'rank', '人', $this->roleUsers()),
                $this->chart('近 7 日操作趋势', 'column', '次', $this->auditTrend()),
            ],
        ];
    }

    private function operationManager(): array
    {
        return [
            'cards' => [
                $this->card('已付 GMV', $this->money($this->paidGmv()), 'fa-sack-dollar', 'success'),
                $this->card('待发货订单', $this->num($this->pendingShip()), 'fa-truck', 'primary'),
                $this->card('在售店铺', $this->num($this->db->table('shops')->where('status', 'active')->count()), 'fa-store', 'info'),
                $this->card('异常订单', $this->num($this->db->table('platform_orders')->where('exception_flag', 1)->count()), 'fa-triangle-exclamation', 'danger'),
            ],
            'charts' => [
                $this->chart('近 7 日已付金额', 'column', '元', $this->gmvTrend()),
                $this->chart('店铺订单量', 'rank', '单', $this->shopOrders()),
            ],
        ];
    }

    private function shopOperator(): array
    {
        return [
            'cards' => [
                $this->card('在售店铺', $this->num($this->db->table('shops')->where('status', 'active')->count()), 'fa-store', 'primary'),
                $this->card('待发货订单', $this->num($this->pendingShip()), 'fa-truck', 'info'),
                $this->card('在售商品', $this->num($this->db->table('products')->where('status', 'listed')->count()), 'fa-box', 'success'),
                $this->card('待处理售后', $this->num($this->aftersalePending()), 'fa-headset', 'warning'),
            ],
            'charts' => [
                $this->chart('近 7 日已付金额', 'column', '元', $this->gmvTrend()),
                $this->chart('店铺订单量', 'rank', '单', $this->shopOrders()),
            ],
        ];
    }

    private function productSpecialist(): array
    {
        $skus = $this->db->table('product_skus')->count();
        $mapped = (int) $this->db->table('platform_sku_mappings')->distinct()->count('sku_id');

        return [
            'cards' => [
                $this->card('SPU', $this->num($this->db->table('products')->count()), 'fa-boxes-stacked', 'primary'),
                $this->card('SKU', $this->num($skus), 'fa-barcode', 'info'),
                $this->card('库存预警 SKU', $this->num($this->warningSkus()), 'fa-triangle-exclamation', 'danger'),
                $this->card('平台映射', $this->num($mapped), 'fa-link', 'success'),
            ],
            'charts' => [
                $this->chart('分类 SKU 分布', 'rank', '个', $this->categorySkus()),
                $this->chart('SKU 平台映射覆盖', 'rank', '个', [
                    ['label' => '已映射', 'value' => $mapped],
                    ['label' => '未映射', 'value' => max(0, $skus - $mapped)],
                ]),
            ],
        ];
    }

    private function integrationSpecialist(): array
    {
        return [
            'cards' => [
                $this->card('接入平台', $this->num($this->db->table('platforms')->count()), 'fa-building', 'primary'),
                $this->card('店铺', $this->num($this->db->table('shops')->count()), 'fa-store', 'info'),
                $this->card('授权临期', $this->num($this->db->table('shops')->whereIn('auth_status', ['expiring', 'expired'])->count()), 'fa-key', 'warning'),
                $this->card('同步任务', $this->num($this->db->table('sync_tasks')->count()), 'fa-plug', 'success'),
            ],
            'charts' => [
                $this->chart('同步任务状态', 'rank', '个', $this->syncStatus()),
                $this->chart('店铺授权状态', 'rank', '家', $this->authStatus()),
            ],
        ];
    }

    private function customerService(): array
    {
        return [
            'cards' => [
                $this->card('待处理售后', $this->num($this->aftersalePending()), 'fa-headset', 'warning'),
                $this->card('售后单', $this->num($this->scoped('after_sales')->count()), 'fa-rotate-left', 'primary'),
                $this->card('客户', $this->num($this->db->table('customers')->count()), 'fa-users', 'info'),
                $this->card('VIP 客户', $this->num($this->vipCustomers()), 'fa-star', 'success'),
            ],
            'charts' => [
                $this->chart('售后类型分布', 'rank', '单', $this->aftersaleType()),
                $this->chart('客户分组分布', 'rank', '人', $this->customerGroups()),
            ],
        ];
    }

    private function warehouseManager(): array
    {
        return [
            'cards' => [
                $this->card('库存预警 SKU', $this->num($this->warningSkus()), 'fa-triangle-exclamation', 'danger'),
                $this->card('可用库存', $this->num($this->db->table('inventories')->sum('available_qty')), 'fa-warehouse', 'primary'),
                $this->card('在途库存', $this->num($this->db->table('inventories')->sum('in_transit_qty')), 'fa-truck-fast', 'info'),
                $this->card('仓库', $this->num($this->db->table('warehouses')->where('status', 'active')->count()), 'fa-warehouse', 'success'),
            ],
            'charts' => [
                $this->chart('各仓可用库存', 'rank', '件', $this->inventoryByWarehouse()),
                $this->chart('预警缺口 TOP5', 'rank', '件', $this->warningTop()),
            ],
        ];
    }

    private function fulfillmentClerk(): array
    {
        return [
            'cards' => [
                $this->card('待发货', $this->num($this->pendingShip()), 'fa-box', 'primary'),
                $this->card('已发货', $this->num($this->db->table('platform_orders')->whereIn('order_status', ['shipped', 'completed'])->count()), 'fa-truck', 'success'),
                $this->card('履约单', $this->num($this->db->table('fulfillment_orders')->count()), 'fa-clipboard-check', 'info'),
                $this->card('库存预警', $this->num($this->warningSkus()), 'fa-triangle-exclamation', 'warning'),
            ],
            'charts' => [
                $this->chart('近 7 日发货量', 'column', '单', $this->shipmentTrend()),
                $this->chart('履约单状态', 'rank', '单', $this->fulfillmentStatus()),
            ],
        ];
    }

    private function financeStaff(): array
    {
        return [
            'cards' => [
                $this->card('已付 GMV', $this->money($this->paidGmv()), 'fa-sack-dollar', 'success'),
                $this->card('待结算金额', $this->money($this->scoped('settlements')->where('status', 'pending')->sum('payable_amount')), 'fa-file-invoice-dollar', 'warning'),
                $this->card('对账差异单', $this->num($this->scoped('reconciles')->where('difference', '!=', 0)->count()), 'fa-scale-balanced', 'danger'),
                $this->card('财务流水', $this->num($this->scoped('financial_transactions')->count()), 'fa-receipt', 'info'),
            ],
            'charts' => [
                $this->chart('近 7 日已付金额', 'column', '元', $this->gmvTrend()),
                $this->chart('店铺应收', 'rank', '元', $this->receivableByShop()),
            ],
        ];
    }

    private function dataAnalyst(): array
    {
        $orders = (int) $this->db->table('platform_orders')->count();
        $gmv = $this->paidGmv();

        return [
            'cards' => [
                $this->card('已付 GMV', $this->money($gmv), 'fa-chart-line', 'success'),
                $this->card('订单量', $this->num($orders), 'fa-cart-shopping', 'primary'),
                $this->card('客单价', $this->money($orders > 0 ? $gmv / $orders : 0), 'fa-calculator', 'info'),
                $this->card('客户', $this->num($this->db->table('customers')->count()), 'fa-users', 'warning'),
            ],
            'charts' => [
                $this->chart('近 7 日 GMV', 'column', '元', $this->gmvTrend()),
                $this->chart('店铺 GMV', 'rank', '元', $this->shopGmv()),
            ],
        ];
    }

    private function auditor(): array
    {
        $weekAgo = Carbon::now()->subDays(7);

        return [
            'cards' => [
                $this->card('审计记录', $this->num($this->db->table('audit_logs')->count()), 'fa-clipboard-list', 'primary'),
                $this->card('今日操作', $this->num($this->db->table('audit_logs')->whereDate('created_at', Carbon::today()->toDateString())->count()), 'fa-clock', 'info'),
                $this->card('近 7 日活跃账号', $this->num($this->db->table('users')->where('last_login_at', '>=', $weekAgo)->count()), 'fa-user-check', 'success'),
                $this->card('受控岗位', $this->num($this->db->table('positions')->where('status', 'active')->count()), 'fa-id-badge', 'secondary'),
            ],
            'charts' => [
                $this->chart('近 7 日操作量', 'column', '次', $this->auditTrend()),
                $this->chart('操作类型分布', 'rank', '次', $this->auditActions()),
            ],
        ];
    }

    // ---- 指标 ----

    private function paidGmv(): float
    {
        return (float) $this->db->table('platform_orders')->where('payment_status', 'paid')->sum('paid_amount');
    }

    private function pendingShip(): int
    {
        return (int) $this->db->table('platform_orders')->where('order_status', 'paid')->count();
    }

    private function aftersalePending(): int
    {
        return (int) $this->scoped('after_sales')->whereIn('status', ['applied', 'approved'])->count();
    }

    private function warningSkus(): int
    {
        return (int) $this->db->table('inventories')->whereColumn('available_qty', '<', 'safety_min')->count();
    }

    private function vipCustomers(): int
    {
        return (int) $this->db->table('customers')
            ->join('customer_groups', 'customer_groups.id', '=', 'customers.group_id')
            ->where('customer_groups.code', 'VIP')
            ->count();
    }

    // ---- 图表 ----

    private function gmvTrend(): array
    {
        return collect(range(6, 0))->map(function (int $days): array {
            $date = Carbon::today()->subDays($days);
            $value = (float) $this->db->table('platform_orders')
                ->where('payment_status', 'paid')
                ->whereDate('paid_at', $date->toDateString())
                ->sum('paid_amount');

            return ['label' => $date->format('m-d'), 'value' => round($value, 2)];
        })->all();
    }

    private function shopOrders(): array
    {
        return $this->db->table('platform_orders')
            ->join('shops', 'shops.id', '=', 'platform_orders.shop_id')
            ->select('shops.name', DB::raw('count(*) as total'))
            ->groupBy('shops.id', 'shops.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => ['label' => (string) $row->name, 'value' => (int) $row->total])
            ->all();
    }

    private function shopGmv(): array
    {
        return $this->db->table('platform_orders')
            ->join('shops', 'shops.id', '=', 'platform_orders.shop_id')
            ->where('platform_orders.payment_status', 'paid')
            ->select('shops.name', DB::raw('sum(platform_orders.paid_amount) as total'))
            ->groupBy('shops.id', 'shops.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => ['label' => (string) $row->name, 'value' => round((float) $row->total, 2)])
            ->all();
    }

    private function categorySkus(): array
    {
        return $this->db->table('product_skus')
            ->join('products', 'products.id', '=', 'product_skus.product_id')
            ->join('categories', 'categories.id', '=', 'products.category_id')
            ->select('categories.name', DB::raw('count(*) as total'))
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('total')
            ->limit(6)
            ->get()
            ->map(fn ($row) => ['label' => (string) $row->name, 'value' => (int) $row->total])
            ->all();
    }

    private function syncStatus(): array
    {
        return $this->statusCounts('sync_tasks', 'status');
    }

    private function authStatus(): array
    {
        return $this->statusCounts('shops', 'auth_status');
    }

    private function aftersaleType(): array
    {
        return $this->statusCounts('after_sales', 'type');
    }

    private function customerGroups(): array
    {
        return $this->db->table('customers')
            ->join('customer_groups', 'customer_groups.id', '=', 'customers.group_id')
            ->select('customer_groups.name', DB::raw('count(*) as total'))
            ->groupBy('customer_groups.id', 'customer_groups.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => ['label' => (string) $row->name, 'value' => (int) $row->total])
            ->all();
    }

    private function inventoryByWarehouse(): array
    {
        return $this->db->table('inventories')
            ->join('warehouses', 'warehouses.id', '=', 'inventories.warehouse_id')
            ->select('warehouses.name', DB::raw('sum(inventories.available_qty) as total'))
            ->groupBy('warehouses.id', 'warehouses.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => ['label' => (string) $row->name, 'value' => (int) $row->total])
            ->all();
    }

    private function warningTop(): array
    {
        return $this->db->table('inventories')
            ->join('product_skus', 'product_skus.id', '=', 'inventories.sku_id')
            ->whereColumn('inventories.available_qty', '<', 'inventories.safety_min')
            ->select('product_skus.sku_code', DB::raw('sum(inventories.safety_min - inventories.available_qty) as gap'))
            ->groupBy('product_skus.id', 'product_skus.sku_code')
            ->orderByDesc('gap')
            ->limit(5)
            ->get()
            ->map(fn ($row) => ['label' => (string) $row->sku_code, 'value' => (int) $row->gap])
            ->all();
    }

    private function shipmentTrend(): array
    {
        return collect(range(6, 0))->map(function (int $days): array {
            $date = Carbon::today()->subDays($days);
            $value = (int) $this->db->table('fulfillment_orders')
                ->whereDate('shipped_at', $date->toDateString())
                ->count();

            return ['label' => $date->format('m-d'), 'value' => $value];
        })->all();
    }

    private function fulfillmentStatus(): array
    {
        return $this->statusCounts('fulfillment_orders', 'status');
    }

    private function receivableByShop(): array
    {
        return $this->scoped('reconciles')
            ->join('shops', 'shops.id', '=', 'reconciles.shop_id')
            ->select('shops.name', DB::raw('sum(reconciles.receivable) as total'))
            ->groupBy('shops.id', 'shops.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => ['label' => (string) $row->name, 'value' => round((float) $row->total, 2)])
            ->all();
    }

    private function roleUsers(): array
    {
        return $this->db->table('users')
            ->join('positions', 'positions.id', '=', 'users.position_id')
            ->select('positions.name', DB::raw('count(*) as total'))
            ->groupBy('positions.id', 'positions.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => ['label' => (string) $row->name, 'value' => (int) $row->total])
            ->all();
    }

    private function auditTrend(): array
    {
        return collect(range(6, 0))->map(function (int $days): array {
            $date = Carbon::today()->subDays($days);
            $value = (int) $this->db->table('audit_logs')
                ->whereDate('created_at', $date->toDateString())
                ->count();

            return ['label' => $date->format('m-d'), 'value' => $value];
        })->all();
    }

    private function auditActions(): array
    {
        return $this->statusCounts('audit_logs', 'action', 6);
    }

    /** 通用分组计数：label 直接使用列值（演示数据以编码为主） */
    private function statusCounts(string $table, string $column, int $limit = 8): array
    {
        return $this->db->table($table)
            ->select($column, DB::raw('count(*) as total'))
            ->groupBy($column)
            ->orderByDesc('total')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => ['label' => (string) ($row->{$column} ?: '未标记'), 'value' => (int) $row->total])
            ->all();
    }

    // ---- 组装 ----

    private function scoped(string $table)
    {
        return TenantContext::scopeQuery($this->db->table($table), $table);
    }

    private function card(string $label, string $value, string $icon, string $tone): array
    {
        return compact('label', 'value', 'icon', 'tone');
    }

    private function chart(string $title, string $type, string $unit, array $series): array
    {
        return compact('title', 'type', 'unit', 'series');
    }

    private function money(float|int|string|null $value): string
    {
        return '¥' . number_format((float) $value, 2);
    }

    private function num(int|float|string|null $value): string
    {
        return number_format((float) $value, 0);
    }
}
