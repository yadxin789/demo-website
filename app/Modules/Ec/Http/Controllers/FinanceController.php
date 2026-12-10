<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use Illuminate\View\View;

class FinanceController extends Controller
{
    public function transactions(): View
    {
        $rows = $this->db()->table('financial_transactions')->join('shops', 'shops.id', '=', 'financial_transactions.shop_id')
            ->select('financial_transactions.*', 'shops.name AS shop_name')->orderBy('id', 'desc')->paginate(10);
        return $this->resourceIndex('财务流水', [
            ['key' => 'occurred_at', 'label' => '时间'], ['key' => 'shop_name', 'label' => '店铺'],
            ['key' => 'type', 'label' => '类型'], ['key' => 'order_no', 'label' => '订单号'],
            ['key' => 'amount', 'label' => '金额'], ['key' => 'channel', 'label' => '渠道'],
        ], $rows, 'finance-transaction');
    }

    public function reconciles(): View
    {
        $rows = $this->db()->table('reconciles')->join('shops', 'shops.id', '=', 'reconciles.shop_id')
            ->select('reconciles.*', 'shops.name AS shop_name')->paginate(10);
        return $this->resourceIndex('店铺对账', [
            ['key' => 'period', 'label' => '账期'], ['key' => 'shop_name', 'label' => '店铺'],
            ['key' => 'order_amount', 'label' => '订单金额'], ['key' => 'refund_amount', 'label' => '退款'],
            ['key' => 'commission', 'label' => '佣金'], ['key' => 'receivable', 'label' => '应收'],
            ['key' => 'status', 'label' => '状态'],
        ], $rows, 'reconcile');
    }

    public function settlements(): View
    {
        $rows = $this->db()->table('settlements')->join('shops', 'shops.id', '=', 'settlements.shop_id')
            ->select('settlements.*', 'shops.name AS shop_name')->paginate(10);
        return $this->resourceIndex('平台结算', [
            ['key' => 'settlement_no', 'label' => '结算单号'], ['key' => 'shop_name', 'label' => '店铺'],
            ['key' => 'period', 'label' => '账期'], ['key' => 'payable_amount', 'label' => '应付'],
            ['key' => 'status', 'label' => '状态'], ['key' => 'settled_at', 'label' => '结算时间'],
        ], $rows, 'settlement');
    }
}
