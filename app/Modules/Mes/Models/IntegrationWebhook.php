<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 对外 Webhook 订阅。
 *
 * secret 使用 Laravel encrypted cast 存储；events 为订阅的事件名数组。
 */
class IntegrationWebhook extends BaseModel
{
    protected $table = 'integration_webhooks';

    protected $casts = [
        'secret' => 'encrypted',
        'events' => 'array',
        'active' => 'bool',
        'last_sent_at' => 'datetime',
        'failure_count' => 'integer',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(IntegrationWebhookDelivery::class, 'webhook_id');
    }

    public function listensTo(string $event): bool
    {
        return in_array($event, $this->events ?? [], true);
    }
}
