<?php

declare(strict_types=1);

namespace App\Modules\Ec\Enums;

/**
 * 商品 SPU 上下架状态。
 */
enum ProductStatus: string
{
    case DRAFT = 'draft';
    case LISTED = 'listed';
    case OFFLINE = 'offline';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => '草稿',
            self::LISTED => '已上架',
            self::OFFLINE => '已下架',
        };
    }

    public static function isValid(string $value): bool
    {
        return self::tryFrom($value) !== null;
    }
}
