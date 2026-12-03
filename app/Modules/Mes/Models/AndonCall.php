<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * AndonCall 安灯呼叫（MES，P0-06）。
 *
 * 状态机：open 待响应 → acknowledged 处理中 → resolved 已解决。
 * escalated / escalation_level 记录超时升级，不改变 status。
 */
class AndonCall extends BaseModel
{
    public const SOURCES = [
        'work_order' => '工单异常',
        'equipment' => '设备异常',
        'quality' => '质量异常',
        'material' => '物料异常',
        'other' => '其他异常',
    ];

    public const SEVERITIES = [
        'low' => '低',
        'medium' => '中',
        'high' => '高',
        'critical' => '紧急',
    ];

    public const STATUSES = [
        'open' => '待响应',
        'acknowledged' => '处理中',
        'resolved' => '已解决',
    ];

    /** 超过多少分钟未响应算超时（升级阈值） */
    public const OVERDUE_MINUTES = 30;

    protected $fillable = [
        'call_no', 'source_type', 'work_order_id', 'equipment_id', 'work_center_id', 'station',
        'title', 'description', 'severity', 'status', 'caller_id', 'responder_id', 'resolution',
        'called_at', 'acknowledged_at', 'resolved_at', 'response_minutes',
        'escalated', 'escalation_level', 'escalated_at', 'escalation_note', 'source',
    ];

    protected $casts = [
        'called_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'resolved_at' => 'datetime',
        'escalated' => 'bool',
        'escalation_level' => 'integer',
        'response_minutes' => 'integer',
    ];

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class);
    }

    public function caller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'caller_id');
    }

    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responder_id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function severityLabel(): string
    {
        return self::SEVERITIES[$this->severity] ?? $this->severity;
    }

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source_type] ?? $this->source_type;
    }

    /** 已等待分钟（未解决按现在、已解决按解决时间） */
    public function waitedMinutes(): int
    {
        $end = $this->resolved_at ?? now();

        return max(0, (int) $this->called_at?->diffInMinutes($end));
    }

    public function isOverdue(): bool
    {
        return $this->status === 'open' && $this->waitedMinutes() >= self::OVERDUE_MINUTES;
    }
}
