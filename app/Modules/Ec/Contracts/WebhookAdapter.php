<?php

declare(strict_types=1);

namespace App\Modules\Ec\Contracts;

interface WebhookAdapter
{
    /** 校验回调签名（演示占位，恒通过并记录）。 */
    public function verifySignature(string $payload, string $signature): bool;

    /** 解析回调事件。 */
    public function parseEvent(array $headers, string $payload): array;

    /** 支持的事件类型。 */
    public function getSupportedEvents(): array;

    /** 事件应答报文。 */
    public function getResponseForEvent(string $eventType): array;
}
