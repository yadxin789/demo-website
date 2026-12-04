<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Inspection 模型（MES）。
 *
 * extends BaseModel：$connection = 'mes'，表名列名都不带产品前缀（MC-01）。
 * 本类不引用 ERP / PM / Shop 的任何类或表（MC-03）。
 */
class Inspection extends BaseModel
{
    protected $fillable = [
        'inspection_no', 'work_order_id', 'operation_id', 'template_id', 'type', 'lot_no', 'result',
        'release_status', 'inspector_id', 'submitted_by', 'released_by', 'released_at', 'release_remark',
        'inspected_at', 'remark',
        'sampling_aql', 'lot_qty', 'sample_size', 'accept_no', 'reject_no', 'sample_defects',
    ];

    protected $casts = [
        'inspected_at' => 'datetime',
        'released_at' => 'datetime',
        'sampling_aql' => 'decimal:2',
        'lot_qty' => 'integer',
        'sample_size' => 'integer',
        'accept_no' => 'integer',
        'reject_no' => 'integer',
        'sample_defects' => 'integer',
    ];

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(WorkOrderOperation::class, 'operation_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(InspectionTemplate::class, 'template_id');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }

    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }

    public function results(): HasMany
    {
        return $this->hasMany(InspectionResult::class);
    }
}