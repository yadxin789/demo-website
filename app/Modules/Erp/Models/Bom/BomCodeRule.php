<?php

namespace App\Modules\Erp\Models\Bom;

/** 料号编码规则：一个大类一条，前缀 + 定长流水。 */
class BomCodeRule extends \App\Modules\Erp\Models\BaseModel
{
    protected $fillable = ['major_code', 'prefix', 'digits', 'next_seq', 'sample'];

    protected $casts = [
        'digits' => 'integer',
        'next_seq' => 'integer',
    ];

    public function pattern(): string
    {
        return $this->prefix . str_pad('1', max(1, (int) $this->digits), '0', STR_PAD_LEFT);
    }
}
