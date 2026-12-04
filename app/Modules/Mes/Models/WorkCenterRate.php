<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * WorkCenterRate 模型（MES P2-03）。
 *
 * 工作中心小时费率卡：人工、机器、制造费用三档费率，用于把报工工时折算成成本。
 * extends BaseModel：$connection = 'mes'。
 */
class WorkCenterRate extends BaseModel
{
    protected $fillable = ['work_center_id', 'labor_rate', 'machine_rate', 'overhead_rate', 'effective_from', 'is_active', 'remark', 'source'];

    protected $casts = [
        'labor_rate' => 'decimal:2',
        'machine_rate' => 'decimal:2',
        'overhead_rate' => 'decimal:2',
        'effective_from' => 'date',
        'is_active' => 'bool',
    ];

    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class);
    }
}
