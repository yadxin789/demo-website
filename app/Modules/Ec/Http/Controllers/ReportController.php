<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Services\TenantContext;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function sales(): View
    {
        $rows = TenantContext::scopeQuery(
            $this->db()->table('platform_orders')->join('shops', 'shops.id', '=', 'platform_orders.shop_id'),
            'shops'
        )
            ->select('shops.name AS shop_name', $this->db()->raw('COUNT(platform_orders.id) AS order_count'),
                $this->db()->raw('SUM(platform_orders.paid_amount) AS gmv'),
                $this->db()->raw('SUM(CASE WHEN platform_orders.exception_flag = 1 THEN 1 ELSE 0 END) AS exception_count'))
            ->where('platform_orders.payment_status', 'paid')->groupBy('shops.name')->get();

        $trend = collect();
        for ($i = 6; $i >= 0; $i--) {
            $day = now()->startOfDay()->subDays($i);
            $stat = TenantContext::scopeQuery($this->db()->table('platform_orders'), 'platform_orders')
                ->whereDate('ordered_at', $day->toDateString())
                ->where('payment_status', 'paid')
                ->select($this->db()->raw('COUNT(*) AS cnt'), $this->db()->raw('SUM(paid_amount) AS gmv'))->first();
            $trend->push([
                'date' => $day->format('m-d'),
                'order_count' => (int) ($stat->cnt ?? 0),
                'gmv' => round((float) ($stat->gmv ?? 0), 2),
            ]);
        }

        return view('ec::report.sales', compact('rows', 'trend'));
    }

    public function salesCsv(): Response
    {
        $rows = TenantContext::scopeQuery(
            $this->db()->table('platform_orders')->join('shops', 'shops.id', '=', 'platform_orders.shop_id'),
            'shops'
        )
            ->select('platform_orders.order_no', 'shops.name AS shop_name', 'platform_orders.buyer_nick',
                'platform_orders.paid_amount', 'platform_orders.order_status', 'platform_orders.currency',
                'platform_orders.local_amount', 'platform_orders.ordered_at')
            ->orderBy('platform_orders.id', 'desc')->limit(500)->get();

        $header = ['订单号', '店铺', '买家', '实付', '状态', '币种', '折算本币', '下单时间'];
        $lines = [implode(',', $header)];
        foreach ($rows as $row) {
            $lines[] = implode(',', [
                $row->order_no, $row->shop_name, $row->buyer_nick, number_format((float) $row->paid_amount, 2),
                $row->order_status, $row->currency, number_format((float) ($row->local_amount ?? $row->paid_amount), 2),
                $row->ordered_at,
            ]);
        }
        $csv = "\xEF\xBB\xBF" . implode("\n", $lines);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="ec-sales-' . now()->format('YmdHis') . '.csv"',
        ]);
    }

    public function products(): View
    {
        $rows = TenantContext::scopeQuery(
            $this->db()->table('product_skus')->join('products', 'products.id', '=', 'product_skus.product_id'),
            'products'
        )
            ->select('products.name AS product_name', 'product_skus.sku_code', 'product_skus.sale_price',
                'product_skus.stock_qty', 'product_skus.cost_price')->orderBy('product_skus.stock_qty')->limit(20)->get();

        return view('ec::report.products', compact('rows'));
    }

    public function aftersale(): View
    {
        $rows = TenantContext::scopeQuery(
            $this->db()->table('after_sales')->join('platform_orders', 'platform_orders.id', '=', 'after_sales.order_id'),
            'after_sales'
        )
            ->select('after_sales.type', $this->db()->raw('COUNT(*) AS count'),
                $this->db()->raw('AVG((julianday(after_sales.handled_at) - julianday(after_sales.created_at)) * 1440) AS avg_minutes'))
            ->groupBy('after_sales.type')->get();

        return view('ec::report.aftersale', compact('rows'));
    }
}
