<?php

declare(strict_types=1);

namespace App\Modules\Ec\Contracts;

interface SettlementAdapter
{
    /** 拉取结算单。 */
    public function fetchSettlements(array $params = []): array;

    /** 结算单详情。 */
    public function fetchSettlementDetail(string $settlementId): array;

    /** 可结算账期。 */
    public function getSettlementPeriods(): array;
}
