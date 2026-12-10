<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $db = DB::connection('ec');
        $orders = $db->table('platform_orders');
        $pendingShip = (clone $orders)->whereIn('order_status', ['paid', 'pending_payment'])->count();
        $completed = (clone $orders)->where('order_status', 'completed')->count();
        $gmv = (clone $orders)->whereIn('payment_status', ['paid'])->sum('paid_amount');
        $aftersalePending = $db->table('after_sales')->whereIn('status', ['applied', 'approved'])->count();
        $warning = $db->table('inventories')->whereColumn('available_qty', '<', 'safety_min')->count();
        $syncFail = $db->table('sync_tasks')->where('status', 'failed')->count();

        $chart = collect(range(6, 0))->map(function ($days) use ($db) {
            $date = now()->subDays($days);
            return [
                'label' => $date->format('m-d'),
                'value' => (float) $db->table('platform_orders')
                    ->where('payment_status', 'paid')
                    ->whereDate('paid_at', $date->toDateString())
                    ->sum('paid_amount'),
            ];
        });

        return view('ec::dashboard.index', compact('pendingShip', 'completed', 'gmv', 'aftersalePending', 'warning', 'syncFail', 'chart'));
    }
}
