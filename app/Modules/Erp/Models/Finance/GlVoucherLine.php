<?php

declare(strict_types=1);

namespace App\Modules\Erp\Models\Finance;

use App\Modules\Erp\Models\BaseModel;

class GlVoucherLine extends BaseModel
{
    protected $table = 'gl_voucher_lines';

    protected $fillable = [
        'voucher_id', 'line_no', 'account_code', 'account_name', 'summary', 'debit', 'credit',
    ];

    protected $casts = [
        'debit' => 'decimal:2',
        'credit' => 'decimal:2',
    ];
}
