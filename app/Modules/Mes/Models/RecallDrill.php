<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 召回演练单（P2-05）。
 *
 * 一张演练单 = 一次「按可疑批次反查影响范围」的固化结果，snapshot 存当时的
 * 批次 / 工单 / 入库 / 隔离 / NG 检验清单，后续批次数据变化不影响历史演练。
 */
class RecallDrill extends BaseModel
{
    public const TRIGGERS = [
        'supplier' => '供应商来料',
        'process' => '制程异常',
        'customer' => '客户投诉',
        'other' => '其他',
    ];

    public const STATUSES = [
        'issued' => '进行中',
        'closed' => '已关闭',
    ];

    protected $table = 'recall_drills';

    protected $fillable = [
        'drill_no', 'lot_no', 'trigger_type', 'reason', 'status', 'depth',
        'affected_lots', 'affected_work_orders', 'affected_receipts',
        'affected_qty', 'quarantined_qty', 'snapshot', 'created_by',
        'issued_by', 'issued_at', 'closed_by', 'closed_at', 'close_note',
    ];

    protected $casts = [
        'snapshot' => 'array',
        'affected_qty' => 'decimal:3',
        'quarantined_qty' => 'decimal:3',
        'issued_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function triggerLabel(): string
    {
        return self::TRIGGERS[$this->trigger_type] ?? $this->trigger_type;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }
}
