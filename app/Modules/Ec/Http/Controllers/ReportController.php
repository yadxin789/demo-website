<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use Illuminate\View\View;

class ReportController extends Controller
{
    public function sales(): View
    {
        $rows = $this->db()->table('platform_orders')->join('shops', 'shops.id', '=', 'platform_orders.shop_id')
            ->select('shops.name AS shop_name', $this->db()->raw('COUNT(platform_orders.id) AS order_count'),
                $this->db()->raw('SUM(platform_orders.paid_amount) AS gmv'),
                $this->db()->raw('SUM(CASE WHEN platform_orders.exception_flag = 1 THEN 1 ELSE 0 END) AS exception_count'))
            ->where('platform_orders.payment_status', 'paid')->groupBy('shops.name')->get();

        return view('ec::report.sales', compact('rows'));
    }

    public function products(): View
    {
        $rows = $this->db()->table('product_skus')
            ->join('products', 'products.id', '=', 'product_skus.product_id')
            ->select('products.name AS product_name', 'product_skus.sku_code', 'product_skus.sale_price',
                'product_skus.stock_qty', 'product_skus.cost_price')->orderBy('product_skus.stock_qty')->limit(20)->get();

        return view('ec::report.products', compact('rows'));
    }

    public function aftersale(): View
    {
        $rows = $this->db()->table('after_sales')
            ->select('after_sales.type', $this->db()->raw('COUNT(*) AS count'),
                $this->db()->raw('AVG((julianday(handled_at) - julianday(created_at)) * 1440) AS avg_minutes'))
            ->groupBy('after_sales.type')->get();

        return view('ec::report.aftersale', compact('rows'));
    }
}
