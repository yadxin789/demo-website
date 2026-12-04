<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * MES 后台操作审计日志。日志只记录后台动作与上下文，不提供编辑、删除接口。
 */
class AuditLog extends Model
{
    public const ACTION_AI_SETTINGS = 'ai_settings';
    public const ACTION_PAYMENT_SETTINGS = 'payment_settings';
    public const ACTION_BACKUP_CREATE = 'backup_create';
    public const ACTION_BACKUP_DOWNLOAD = 'backup_download';
    public const ACTION_BACKUP_RESTORE = 'backup_restore';
    public const ACTION_CACHE_CLEAR = 'cache_clear';
    public const ACTION_HISTORY_PURGE = 'history_purge';
    public const ACTION_TRASH_RESTORE = 'trash_restore';
    public const ACTION_TRASH_FORCE_DELETE = 'trash_force_delete';
    public const ACTION_MASTER_DELETE = 'master_delete';
    public const ACTION_WORK_ORDER_RELEASE = 'work_order_release';
    public const ACTION_PRODUCTION_REPORT = 'production_report';
    public const ACTION_MATERIAL_ISSUE = 'material_issue';
    public const ACTION_INSPECTION_SUBMIT = 'inspection_submit';
    public const ACTION_EQUIPMENT_REPAIR = 'equipment_repair';
    public const ACTION_SHIFT_HANDOVER = 'shift_handover';
    public const ACTION_SHIFT_CONFIRM = 'shift_confirm';
    public const ACTION_INTEGRATION_TOKEN_CREATE = 'integration_token_create';
    public const ACTION_INTEGRATION_TOKEN_REVOKE = 'integration_token_revoke';
    public const ACTION_INTEGRATION_WEBHOOK_CREATE = 'integration_webhook_create';
    public const ACTION_INTEGRATION_WEBHOOK_UPDATE = 'integration_webhook_update';
    public const ACTION_INTEGRATION_WEBHOOK_TOGGLE = 'integration_webhook_toggle';
    public const ACTION_INTEGRATION_WEBHOOK_TEST = 'integration_webhook_test';
    public const ACTION_INTEGRATION_WEBHOOK_DELETE = 'integration_webhook_delete';
    public const ACTION_ENERGY_READING = 'energy_reading';
    public const ACTION_ENVIRONMENT_READING = 'environment_reading';
    public const ACTION_EQUIPMENT_HEALTH = 'equipment_health';
    public const ACTION_COST_ENTRY = 'cost_entry';
    public const ACTION_COST_RATE = 'cost_rate';
    public const ACTION_DOC_VERSION = 'document_version';
    public const ACTION_DOC_SIGN = 'document_signature';
    public const ACTION_RECALL_DRILL = 'recall_drill';
    public const ACTION_AI_INSIGHT = 'ai_insight';

    public $timestamps = false;

    protected $connection = 'mes';

    protected $table = 'audit_logs';

    protected $fillable = ['actor_id', 'action', 'summary', 'context', 'created_at'];

    protected $casts = [
        'context' => 'array',
        'created_at' => 'datetime',
    ];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @param array<string, mixed> $context */
    public static function record(string $action, string $summary, array $context = []): void
    {
        static::create([
            'actor_id' => auth('mes')->id(),
            'action' => $action,
            'summary' => mb_substr($summary, 0, 255),
            'context' => $context,
            'created_at' => now(),
        ]);

        // 业务审计顺带触发 Webhook；没有订阅时服务内部直接返回。
        try {
            app(\App\Modules\Mes\Services\WebhookService::class)->dispatchForAudit($action, $summary, $context);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
