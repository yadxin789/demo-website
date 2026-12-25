<?php

declare(strict_types=1);

namespace App\Modules\Ec\Enums;

/**
 * 订单状态机：状态取值与合法流转集中收口，控制器校验统一引用本枚举。
 */
enum OrderStatus: string
{
    case PENDING_PAYMENT = 'pending_payment';
    case PAID = 'paid';
    case SHIPPED = 'shipped';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PENDING_PAYMENT => '待付款',
            self::PAID => '待发货',
            self::SHIPPED => '已发货',
            self::COMPLETED => '已完成',
            self::CANCELLED => '已取消',
        };
    }

    /**
     * 合法流转表。
     *
     * @return array<string, list<string>>
     */
    private static function transitions(): array
    {
        return [
            self::PENDING_PAYMENT->value => [self::PAID->value, self::CANCELLED->value],
            self::PAID->value => [self::SHIPPED->value, self::CANCELLED->value],
            self::SHIPPED->value => [self::COMPLETED->value],
            self::COMPLETED->value => [],
            self::CANCELLED->value => [],
        ];
    }

    public static function isValid(string $value): bool
    {
        return self::tryFrom($value) !== null;
    }

    public static function canTransition(string $from, string $to): bool
    {
        $allowed = self::transitions()[$from] ?? [];
        return in_array($to, $allowed, true);
    }
}
