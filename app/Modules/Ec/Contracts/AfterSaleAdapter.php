<?php

declare(strict_types=1);

namespace App\Modules\Ec\Contracts;

interface AfterSaleAdapter
{
    /** 拉取售后单。 */
    public function fetchAfterSales(array $params = []): array;

    /** 推送退款/售后申请到平台。 */
    public function pushRefund(array $refundData): array;

    /** 售后单详情。 */
    public function fetchAfterSaleDetail(string $afterSaleId): array;

    /** 确认退货。 */
    public function confirmReturn(array $returnData): array;
}
