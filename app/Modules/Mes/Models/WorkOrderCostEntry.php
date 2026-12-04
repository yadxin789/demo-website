<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * WorkOrderCostEntry 模型（MES P2-03）。
 *
 * 工单费用条目：外协加工、运输、返工、能耗分摊等手工归集费用。
 * 金额允许为负数，用于冲销登记错误的条目。
 * extends BaseModel：$connection = 'mes'。
 */
class WorkOrderCostEntry extends BaseModel
{
    protected $fillable = ['work_order_id', 'type', 'label', 'amount', 'occurred_on', 'note', 'source', 'created_by'];

    protected $casts = ['amount' => 'decimal:2', 'occurred_on' => 'date'];

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
