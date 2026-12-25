<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use Illuminate\Support\Facades\DB;

/**
 * 财务对账与结算规则：对账差异判定与确认、结算到账登记。
 * 查询与筛选留在控制器。
 */
class FinanceService
{
    public function db()
    {
        return DB::connection('ec');
    }

    /**
     * 确认对账：存在非零差异标记 diff，否则标记 confirmed。返回最终状态。
     */
    public function confirmReconcile(object $row): string
    {
        $status = abs((float) $row->difference) > 0.001 ? 'diff' : 'confirmed';
        $this->db()->table('reconciles')->where('id', $row->id)->update([
            'status' => $status, 'updated_at' => now(),
        ]);
        EcAuditLogger::log('reconcile.confirm', (string) $row->id, ['status' => $status]);

        return $status;
    }

    /**
     * 登记结算到账。
     */
    public function markSettled(object $settlement): void
    {
        $this->db()->table('settlements')->where('id', $settlement->id)->update([
            'status' => 'settled', 'settled_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('settlement.arrive', $settlement->settlement_no, ['amount' => $settlement->payable_amount]);
    }
}
