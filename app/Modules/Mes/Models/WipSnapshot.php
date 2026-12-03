<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

/**
 * WipSnapshot 每日 WIP 汇总快照（MES P1-03）。
 */
class WipSnapshot extends BaseModel
{
    protected $fillable = ['snapshot_date', 'wip_qty', 'ops_count', 'orders_count', 'overdue_ops', 'avg_dwell_hours', 'source'];

    protected $casts = [
        'snapshot_date' => 'date',
        'wip_qty' => 'integer',
        'ops_count' => 'integer',
        'orders_count' => 'integer',
        'overdue_ops' => 'integer',
        'avg_dwell_hours' => 'decimal:1',
    ];
}
