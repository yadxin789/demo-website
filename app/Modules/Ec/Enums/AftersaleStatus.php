<?php

declare(strict_types=1);

namespace App\Modules\Ec\Enums;

/**
 * 售后工单状态：申请 → 审核通过/驳回 → 完成。
 */
enum AftersaleStatus: string
{
    case APPLIED = 'applied';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
    case COMPLETED = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::APPLIED => '待处理',
            self::APPROVED => '已通过',
            self::REJECTED => '已驳回',
            self::COMPLETED => '已完成',
        };
    }

    private static function transitions(): array
    {
        return [
            self::APPLIED->value => [self::APPROVED->value, self::REJECTED->value],
            self::APPROVED->value => [self::COMPLETED->value],
            self::REJECTED->value => [],
            self::COMPLETED->value => [],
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
