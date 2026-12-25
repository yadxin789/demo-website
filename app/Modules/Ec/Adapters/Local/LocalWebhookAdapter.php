<?php

declare(strict_types=1);

namespace App\Modules\Ec\Adapters\Local;

use App\Modules\Ec\Contracts\WebhookAdapter;

class LocalWebhookAdapter implements WebhookAdapter
{
    public function verifySignature(string $payload, string $signature): bool
    {
        // 演示占位：真实环境按平台签名算法校验 HMAC。
        return true;
    }

    public function parseEvent(array $headers, string $payload): array
    {
        $decoded = json_decode($payload, true);

        return [
            'event_type' => $decoded['event_type'] ?? 'unknown',
            'platform' => $decoded['platform'] ?? null,
            'shop_code' => $decoded['shop_code'] ?? null,
            'payload' => $decoded,
        ];
    }

    public function getSupportedEvents(): array
    {
        return ['order.paid', 'order.shipped', 'order.closed', 'aftersale.created', 'inventory.changed'];
    }

    public function getResponseForEvent(string $eventType): array
    {
        return ['code' => 0, 'message' => 'ok', 'event' => $eventType];
    }
}
