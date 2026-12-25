<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use Illuminate\Support\Facades\DB;

/**
 * 币种与汇率：建档更新与审计。唯一性、存在性校验留在控制器。
 */
class CurrencyService
{
    public function db()
    {
        return DB::connection('ec');
    }

    /**
     * 建档币种。
     */
    public function createCurrency(array $data): void
    {
        $this->db()->table('currencies')->insert($data + [
            'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('currency.create', $data['code'], ['name' => $data['name']]);
    }

    /**
     * 更新币种资料。
     */
    public function updateCurrency(object $currency, array $data): void
    {
        $this->db()->table('currencies')->where('id', $currency->id)->update($data + ['updated_at' => now()]);
        EcAuditLogger::log('currency.update', $currency->code, ['name' => $data['name']]);
    }

    /**
     * 录入汇率，来源标记为手工录入。
     */
    public function createRate(array $data): void
    {
        $this->db()->table('exchange_rates')->insert($data + [
            'source' => 'manual', 'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('rate.create', $data['base_code'] . '->' . $data['target_code'], ['rate' => $data['rate']]);
    }

    /**
     * 更新汇率。
     */
    public function updateRate(object $rate, array $data): void
    {
        $this->db()->table('exchange_rates')->where('id', $rate->id)->update($data + ['updated_at' => now()]);
        EcAuditLogger::log('rate.update', $rate->base_code . '->' . $rate->target_code, ['rate' => $data['rate']]);
    }
}
