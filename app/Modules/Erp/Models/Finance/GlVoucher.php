<?php

declare(strict_types=1);

namespace App\Modules\Erp\Models\Finance;

use App\Modules\Erp\Models\BaseModel;

class GlVoucher extends BaseModel
{
    protected $fillable = [
        'voucher_no', 'period_code', 'voucher_date', 'summary', 'status',
        'source_type', 'source_id', 'source_no',
        'total_debit', 'total_credit', 'created_by', 'posted_by', 'posted_at',
    ];

    protected $casts = [
        'voucher_date' => 'date',
        'posted_at' => 'datetime',
        'total_debit' => 'decimal:2',
        'total_credit' => 'decimal:2',
    ];

    public function lines()
    {
        return $this->hasMany(GlVoucherLine::class, 'voucher_id')->orderBy('line_no');
    }

    public function isBalanced(): bool
    {
        return abs((float) $this->total_debit - (float) $this->total_credit) < 0.005;
    }
}
