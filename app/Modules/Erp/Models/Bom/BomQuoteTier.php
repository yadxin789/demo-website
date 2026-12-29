<?php

namespace App\Modules\Erp\Models\Bom;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 阶梯报价：同物料可挂多家供应商的多个 MOQ 档位，取"满足需求量的最高档"。 */
class BomQuoteTier extends \App\Modules\Erp\Models\BaseModel
{
    protected $fillable = [
        'material_id', 'part_number', 'supplier_id', 'spn', 'moq', 'unit_price',
        'currency', 'valid_from', 'valid_to', 'note',
    ];

    protected $casts = [
        'moq' => 'float',
        'unit_price' => 'float',
        'valid_from' => 'date',
        'valid_to' => 'date',
    ];

    public function material(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Erp\Models\MasterData\Material::class, 'material_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Erp\Models\MasterData\Supplier::class, 'supplier_id');
    }
}
