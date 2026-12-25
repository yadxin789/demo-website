<?php

declare(strict_types=1);

namespace App\Modules\Ec\Enums;

/**
 * 库存单据类型。
 */
enum InventoryDocType: string
{
    case INBOUND = 'inbound';
    case OUTBOUND = 'outbound';
    case ADJUST = 'adjust';
    case TRANSFER = 'transfer';
    case CHECK = 'check';

    public function label(): string
    {
        return match ($this) {
            self::INBOUND => '入库',
            self::OUTBOUND => '出库',
            self::ADJUST => '调整',
            self::TRANSFER => '调拨',
            self::CHECK => '盘点',
        };
    }

    public static function isValid(string $value): bool
    {
        return self::tryFrom($value) !== null;
    }
}
