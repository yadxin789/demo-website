<?php

declare(strict_types=1);

namespace App\Modules\Ec\Contracts;

interface PlatformCapabilities
{
    public function getPlatformCode(): string;

    public function getApiVersion(): string;

    public function supportsProductPull(): bool;

    public function supportsProductPush(): bool;

    public function supportsInventoryPush(): bool;

    public function supportsOrderPull(): bool;

    public function supportsShipmentPush(): bool;

    public function supportsAfterSalePull(): bool;

    public function supportsRefundPush(): bool;

    public function supportsSettlementPull(): bool;

    public function supportsWebhook(): bool;

    public function getRateLimit(): array;

    public function getSupportedOrderStatuses(): array;

    public function getSupportedAfterSaleTypes(): array;
}
