<?php

declare(strict_types=1);

namespace App\Modules\Ec\Contracts;

interface OrderAdapter
{
    /** 拉取平台订单列表（演示环境读取本地库样例）。 */
    public function fetchOrders(array $params = []): array;

    /** 拉取单个平台订单详情。 */
    public function fetchOrderDetail(string $orderId): array;

    /** 确认接单。 */
    public function confirmOrder(string $orderId): array;

    /** 取消平台订单。 */
    public function cancelOrder(string $orderId, string $reason): array;

    /** 平台订单状态 → EC 标准状态映射表。 */
    public function getOrderStatusMap(): array;
}
