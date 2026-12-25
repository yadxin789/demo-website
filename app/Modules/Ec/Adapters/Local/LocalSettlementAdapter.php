<?php

declare(strict_types=1);

namespace App\Modules\Ec\Adapters\Local;

use App\Modules\Ec\Contracts\SettlementAdapter;
use Illuminate\Support\Facades\DB;

class LocalSettlementAdapter implements SettlementAdapter
{
    public function fetchSettlements(array $params = []): array
    {
        return DB::connection('ec')->table('settlements')->orderBy('id', 'desc')->limit(50)
            ->get()->map(fn (object $row) => (array) $row)->all();
    }

    public function fetchSettlementDetail(string $settlementId): array
    {
        $row = DB::connection('ec')->table('settlements')->where('settlement_no', $settlementId)->first();

        return $row ? (array) $row : ['not_found' => $settlementId];
    }

    public function getSettlementPeriods(): array
    {
        return DB::connection('ec')->table('settlements')->orderBy('period', 'desc')->distinct()->pluck('period')->all();
    }
}
