<?php

declare(strict_types=1);

namespace App\Modules\Ec\Contracts;

interface ShipmentAdapter
{
    /** 回传发货信息。 */
    public function pushShipment(array $orderData): array;

    /** 拉取物流轨迹。 */
    public function fetchShipmentStatus(array $shipmentData): array;

    /** 支持的物流公司。 */
    public function getSupportedCarriers(): array;

    /** 支持的配送方式。 */
    public function getSupportedShipmentMethods(): array;
}
