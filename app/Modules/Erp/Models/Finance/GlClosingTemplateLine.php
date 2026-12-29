<?php

declare(strict_types=1);

namespace App\Modules\Erp\Models\Finance;

use App\Modules\Erp\Models\BaseModel;

/**
 * 期末结转模板行：一条两腿分录（借 X / 贷 Y），金额按 basis 取数。
 */
class GlClosingTemplateLine extends BaseModel
{
    public const BASES = [
        'fixed' => '固定金额',
        'balance_rate' => '按科目期末余额 × 比例',
        'period_rate' => '按科目本期发生额 × 比例',
    ];

    protected $fillable = [
        'template_id', 'line_no', 'debit_account', 'credit_account',
        'basis', 'source_account', 'rate', 'fixed_amount', 'summary',
    ];

    protected $casts = [
        'rate' => 'decimal:4',
        'fixed_amount' => 'decimal:2',
    ];

    public function template()
    {
        return $this->belongsTo(GlClosingTemplate::class, 'template_id');
    }

    public function basisLabel(): string
    {
        return self::BASES[$this->basis] ?? $this->basis;
    }
}