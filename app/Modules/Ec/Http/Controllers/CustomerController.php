<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(): View
    {
        $rows = $this->db()->table('customers')
            ->leftJoin('customer_groups', 'customer_groups.id', '=', 'customers.group_id')
            ->select('customers.*', 'customer_groups.name AS group_name')->paginate(10);

        return $this->resourceIndex('客户列表', [
            ['key' => 'nickname', 'label' => '客户'], ['key' => 'group_name', 'label' => '分组'],
            ['key' => 'total_orders', 'label' => '订单数'], ['key' => 'total_amount', 'label' => '累计金额'],
            ['key' => 'last_order_at', 'label' => '最近下单'],
        ], $rows, 'customer');
    }

    public function groups(): View
    {
        $rows = $this->db()->table('customer_groups')->paginate(10);
        return $this->resourceIndex('客户分组', [
            ['key' => 'code', 'label' => '编码'], ['key' => 'name', 'label' => '分组'],
            ['key' => 'rule', 'label' => '规则'], ['key' => 'remark', 'label' => '备注'],
        ], $rows, 'customer-group');
    }
}
