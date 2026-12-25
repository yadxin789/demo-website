<?php

declare(strict_types=1);

namespace App\Modules\Ec\Enums;

/**
 * 审批实例状态。
 */
enum ApprovalStatus: string
{
    case SUBMITTED = 'submitted';
    case PROCESSING = 'processing';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::SUBMITTED => '待审批',
            self::PROCESSING => '审批中',
            self::APPROVED => '已通过',
            self::REJECTED => '已驳回',
        };
    }

    public static function isValid(string $value): bool
    {
        return self::tryFrom($value) !== null;
    }

    public static function isClosed(string $value): bool
    {
        return in_array($value, [self::APPROVED->value, self::REJECTED->value], true);
    }
}
