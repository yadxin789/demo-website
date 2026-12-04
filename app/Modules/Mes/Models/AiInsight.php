<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * AI 辅助分析记录（P2-06）。
 *
 * 四类：schedule 排产建议、anomaly 异常预测、knowledge 知识问答、vision 视觉质检。
 * payload 是当时生成的完整证据快照，页面只读渲染，不在展示时重新计算。
 */
class AiInsight extends BaseModel
{
    public const TYPES = [
        'schedule' => '排产建议',
        'anomaly' => '异常预测',
        'knowledge' => '知识问答',
        'vision' => '视觉质检',
    ];

    public const RISKS = [
        'info' => '提示',
        'low' => '低',
        'medium' => '中',
        'high' => '高',
        'critical' => '紧急',
    ];

    protected $table = 'ai_insights';

    protected $fillable = [
        'insight_no', 'type', 'title', 'risk_level', 'score', 'summary', 'payload',
        'source_count', 'model', 'generated_by', 'generated_at',
        'acked_by', 'acked_at', 'ack_note',
    ];

    protected $casts = [
        'payload' => 'array',
        'score' => 'decimal:1',
        'generated_at' => 'datetime',
        'acked_at' => 'datetime',
    ];

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function riskLabel(): string
    {
        return self::RISKS[$this->risk_level] ?? $this->risk_level;
    }

    public function isAcked(): bool
    {
        return $this->acked_at !== null;
    }
}
