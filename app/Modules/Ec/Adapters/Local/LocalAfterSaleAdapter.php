<?php

declare(strict_types=1);

namespace App\Modules\Ec\Adapters\Local;

use App\Modules\Ec\Contracts\AfterSaleAdapter;
use App\Modules\Ec\Services\TenantContext;
use Illuminate\Support\Facades\DB;

class LocalAfterSaleAdapter implements AfterSaleAdapter
{
    public function fetchAfterSales(array $params = []): array
    {
        return TenantContext::scopeQuery(DB::connection('ec')->table('after_sales'), 'after_sales')
            ->orderBy('id', 'desc')->limit(50)
            ->get()->map(fn (object $row) => (array) $row)->all();
    }

    public function pushRefund(array $refundData): array
    {
        return ['simulated' => true, 'action' => 'refund', 'aftersale_no' => $refundData['aftersale_no'] ?? null, 'message' => '本地模拟：退款申请已推送'];
    }

    public function fetchAfterSaleDetail(string $afterSaleId): array
    {
        $row = TenantContext::scopeQuery(DB::connection('ec')->table('after_sales'), 'after_sales')
            ->where('aftersale_no', $afterSaleId)->first();

        return $row ? (array) $row : ['not_found' => $afterSaleId];
    }

    public function confirmReturn(array $returnData): array
    {
        return ['simulated' => true, 'action' => 'return', 'message' => '本地模拟：退货已确认'];
    }
}
