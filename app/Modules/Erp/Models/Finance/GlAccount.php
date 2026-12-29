<?php

declare(strict_types=1);

namespace App\Modules\Erp\Models\Finance;

use App\Modules\Erp\Models\BaseModel;

class GlAccount extends BaseModel
{
    protected $fillable = [
        'account_code', 'account_name', 'account_type', 'direction',
        'parent_code', 'level', 'is_active', 'remark',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'level' => 'integer',
    ];

    public const TYPES = [
        'asset' => '资产',
        'liability' => '负债',
        'equity' => '所有者权益',
        'income' => '收入',
        'expense' => '成本费用',
    ];

    public function typeLabel(): string
    {
        return self::TYPES[$this->account_type] ?? $this->account_type;
    }
}
