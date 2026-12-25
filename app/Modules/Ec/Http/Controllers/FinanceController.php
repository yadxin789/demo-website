<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Services\FinanceService;
use App\Modules\Ec\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FinanceController extends Controller
{
    public function transactions(Request $request): View
    {
        $query = TenantContext::scopeQuery($this->db()->table('financial_transactions')->join('shops', 'shops.id', '=', 'financial_transactions.shop_id'), 'financial_transactions')
            ->select('financial_transactions.*', 'shops.name AS shop_name');

        if ($shopId = $request->query('shop_id')) {
            $query->where('financial_transactions.shop_id', (int) $shopId);
        }
        if ($keyword = trim((string) $request->query('keyword', ''))) {
            $query->where(function ($q) use ($keyword) {
                $q->where('financial_transactions.order_no', 'like', "%{$keyword}%")
                    ->orWhere('financial_transactions.channel', 'like', "%{$keyword}%");
            });
        }

        $rows = $query->orderBy('financial_transactions.id', 'desc')->paginate(10)->appends($request->query());
        return $this->resourceIndex('财务流水', [
            ['key' => 'occurred_at', 'label' => '时间'], ['key' => 'shop_name', 'label' => '店铺'],
            ['key' => 'type', 'label' => '类型'], ['key' => 'order_no', 'label' => '订单号'],
            ['key' => 'amount', 'label' => '金额'], ['key' => 'channel', 'label' => '渠道'],
        ], $rows, 'finance-transaction', filterPartial: 'ec::partials.filters', filterData: $this->filterData());
    }

    public function reconciles(Request $request): View
    {
        $query = TenantContext::scopeQuery($this->db()->table('reconciles')->join('shops', 'shops.id', '=', 'reconciles.shop_id'), 'reconciles')
            ->select('reconciles.*', 'shops.name AS shop_name');

        if ($shopId = $request->query('shop_id')) {
            $query->where('reconciles.shop_id', (int) $shopId);
        }
        if ($status = $request->query('status')) {
            $query->where('reconciles.status', $status);
        }

        $rows = $query->orderBy('reconciles.id', 'desc')->paginate(10)->appends($request->query());
        return $this->resourceIndex('店铺对账', [
            ['key' => 'period', 'label' => '账期'], ['key' => 'shop_name', 'label' => '店铺'],
            ['key' => 'order_amount', 'label' => '订单金额'], ['key' => 'refund_amount', 'label' => '退款'],
            ['key' => 'commission', 'label' => '佣金'], ['key' => 'receivable', 'label' => '应收'],
            ['key' => 'difference', 'label' => '差异'], ['key' => 'status', 'label' => '状态'],
        ], $rows, 'reconcile', null, null, [[
            'route' => 'ec.reconcile.confirm', 'method' => 'POST', 'variant' => 'btn-outline-success',
            'label' => '确认对账', 'confirm' => '确认该对账单已核对一致？',
        ]], filterPartial: 'ec::partials.filters', filterData: $this->filterData([
            'pending' => '待对账', 'confirmed' => '已确认', 'diff' => '存在差异',
        ]));
    }

    public function reconcileConfirm(int $id): RedirectResponse
    {
        $row = TenantContext::scopeQuery($this->db()->table('reconciles')->join('shops', 'shops.id', '=', 'reconciles.shop_id'), 'reconciles')->where('id', $id)->firstOrFail();
        $status = app(FinanceService::class)->confirmReconcile($row);

        return redirect()->route('ec.finance.reconciles')->with('status', $status === 'diff' ? '对账存在差异，已标记待处理' : '对账已确认');
    }

    public function settlementArrive(int $id): RedirectResponse
    {
        $row = TenantContext::scopeQuery($this->db()->table('settlements')->join('shops', 'shops.id', '=', 'settlements.shop_id'), 'settlements')->where('id', $id)->firstOrFail();
        app(FinanceService::class)->markSettled($row);

        return redirect()->route('ec.finance.settlements')->with('status', '结算到账已登记');
    }

    public function settlements(Request $request): View
    {
        $query = TenantContext::scopeQuery($this->db()->table('settlements')->join('shops', 'shops.id', '=', 'settlements.shop_id'), 'settlements')
            ->select('settlements.*', 'shops.name AS shop_name');

        if ($shopId = $request->query('shop_id')) {
            $query->where('settlements.shop_id', (int) $shopId);
        }
        if ($status = $request->query('status')) {
            $query->where('settlements.status', $status);
        }

        $rows = $query->orderBy('settlements.id', 'desc')->paginate(10)->appends($request->query());
        return $this->resourceIndex('平台结算', [
            ['key' => 'settlement_no', 'label' => '结算单号'], ['key' => 'shop_name', 'label' => '店铺'],
            ['key' => 'period', 'label' => '账期'], ['key' => 'payable_amount', 'label' => '应付'],
            ['key' => 'status', 'label' => '状态'], ['key' => 'settled_at', 'label' => '结算时间'],
        ], $rows, 'settlement', null, null, [[
            'route' => 'ec.settlement.arrive', 'method' => 'POST', 'variant' => 'btn-outline-primary',
            'label' => '登记到账', 'confirm' => '确认该笔结算已到账？',
        ]], filterPartial: 'ec::partials.filters', filterData: $this->filterData([
            'pending' => '待结算', 'settled' => '已到账',
        ]));
    }

    private function filterData(array $statuses = []): array
    {
        return [
            'filterShops' => TenantContext::scopeQuery($this->db()->table('shops'), 'shops')->orderBy('id')->get(['id', 'name']),
            'filterStatuses' => $statuses,
            'filterKeywordLabel' => '订单号 / 渠道',
            'filterDateRange' => false,
        ];
    }
}
