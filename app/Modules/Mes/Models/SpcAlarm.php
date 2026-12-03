<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SpcAlarm 模型（MES P0-03）。
 *
 * 超限告警：规格超差（spec）或过程失控（control），由检验提交时自动落库，
 * 质检员在 SPC 页面逐条确认。
 */
class SpcAlarm extends BaseModel
{
    protected $fillable = [
        'inspection_id', 'inspection_no', 'template_id', 'operation_id', 'item_name',
        'value', 'lsl', 'usl', 'rule', 'severity', 'message', 'status', 'ack_by', 'ack_at',
    ];

    protected $casts = [
        'value' => 'float',
        'lsl' => 'float',
        'usl' => 'float',
        'ack_at' => 'datetime',
    ];

    public const RULES = [
        'spec' => '规格超差',
        'control' => '过程失控',
    ];

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(InspectionTemplate::class, 'template_id');
    }

    public function ackUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ack_by');
    }
}
