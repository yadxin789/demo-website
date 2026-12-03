<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Webhook 投递日志。每次事件发给每个订阅都留一条，失败保留错误与响应体。
 */
class IntegrationWebhookDelivery extends BaseModel
{
    protected $table = 'integration_webhook_deliveries';

    protected $casts = [
        'payload' => 'array',
        'response_code' => 'integer',
        'attempts' => 'integer',
        'delivered_at' => 'datetime',
    ];

    public function webhook(): BelongsTo
    {
        return $this->belongsTo(IntegrationWebhook::class, 'webhook_id');
    }
}
