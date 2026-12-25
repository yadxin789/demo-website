<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services\Platform;

use App\Modules\Ec\Adapters\Local\LocalAfterSaleAdapter;
use App\Modules\Ec\Adapters\Local\LocalAuthorizationAdapter;
use App\Modules\Ec\Adapters\Local\LocalInventoryAdapter;
use App\Modules\Ec\Adapters\Local\LocalOrderAdapter;
use App\Modules\Ec\Adapters\Local\LocalProductAdapter;
use App\Modules\Ec\Adapters\Local\LocalSettlementAdapter;
use App\Modules\Ec\Adapters\Local\LocalShipmentAdapter;
use App\Modules\Ec\Adapters\Local\LocalWebhookAdapter;
use RuntimeException;

/**
 * 适配器工厂：按配置 driver 解析平台适配器。
 *
 * 演示环境 driver=local，返回本地模拟适配器；driver=http 仅预留骨架，
 * 不在演示环境注册任何真实外网客户端（local_adapter_only 开关兜底）。
 */
class AdapterFactory
{
    private const LOCAL_MAP = [
        'order' => LocalOrderAdapter::class,
        'product' => LocalProductAdapter::class,
        'inventory' => LocalInventoryAdapter::class,
        'aftersale' => LocalAfterSaleAdapter::class,
        'settlement' => LocalSettlementAdapter::class,
        'shipment' => LocalShipmentAdapter::class,
        'authorization' => LocalAuthorizationAdapter::class,
        'webhook' => LocalWebhookAdapter::class,
    ];

    public function driver(): string
    {
        return (string) config('ec.adapters.driver', 'local');
    }

    /**
     * @return object
     */
    public function make(string $adapter)
    {
        if (! isset(self::LOCAL_MAP[$adapter])) {
            throw new RuntimeException("未知平台适配器：{$adapter}");
        }

        if ($this->driver() === 'http') {
            // 预留真实客户端骨架：后续在此按 adapter 注入 HTTP/SDK 实现。
            throw new RuntimeException('真实平台客户端尚未启用，当前仅支持本地模拟适配器');
        }

        return app(self::LOCAL_MAP[$adapter]);
    }

    /**
     * @return array<int, string>
     */
    public function adapters(): array
    {
        return array_keys(self::LOCAL_MAP);
    }
}
