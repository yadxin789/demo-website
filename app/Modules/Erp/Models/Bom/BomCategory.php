<?php

namespace App\Modules\Erp\Models\Bom;

/**
 * 物料分类目录（6 大类 / 中类 / 小类），一行一个最小节点。
 * path 形如 EL/04/02；六类子表按大类码 EL/PL/HW/AS/AX/PK 对应。
 */
class BomCategory extends \App\Modules\Erp\Models\BaseModel
{
    protected $fillable = [
        'major_code', 'major_name', 'mid_code', 'mid_name', 'small_code', 'small_name',
        'path', 'sort_order', 'is_custom',
    ];

    protected $casts = [
        'is_custom' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function label(): string
    {
        return trim(($this->mid_name ?? '') . ' / ' . ($this->small_name ?? ''), ' /');
    }
}
