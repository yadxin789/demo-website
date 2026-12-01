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
    public const ACTION_CACHE_CLEAR = 'cache_clear';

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
    }
}
