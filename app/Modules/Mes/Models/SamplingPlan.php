<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

/**
 * SamplingPlan 抽样方案（MES P1-04）。
 *
 * 按「批量区间 + AQL + 检验水平」检索：给出样本量 n、接收数 Ac、拒收数 Re。
 */
class SamplingPlan extends BaseModel
{
    protected $fillable = [
        'code', 'name', 'standard', 'inspection_level', 'aql',
        'lot_min', 'lot_max', 'sample_size', 'accept_no', 'reject_no',
        'severity', 'is_active', 'note', 'source',
    ];

    protected $casts = [
        'aql' => 'decimal:2',
        'lot_min' => 'integer',
        'lot_max' => 'integer',
        'sample_size' => 'integer',
        'accept_no' => 'integer',
        'reject_no' => 'integer',
        'is_active' => 'bool',
    ];

    /** 批量范围的可读文本。 */
    public function lotRange(): string
    {
        if ($this->lot_max === null) {
            return $this->lot_min . ' 件以上';
        }

        return $this->lot_min . '–' . $this->lot_max . ' 件';
    }
}
