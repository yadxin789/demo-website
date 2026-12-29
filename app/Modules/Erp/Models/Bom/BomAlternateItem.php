<?php

namespace App\Modules\Erp\Models\Bom;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 替代料明细：full 完全可替代 / limited 有条件替代（必须写限制备注）。 */
class BomAlternateItem extends \App\Modules\Erp\Models\BaseModel
{
    public const LEVEL_FULL = 'full';

    public const LEVEL_LIMITED = 'limited';

    public const LEVELS = [
        self::LEVEL_FULL => '完全替代',
        self::LEVEL_LIMITED => '有限替代',
    ];

    protected $fillable = [
        'group_id', 'material_id', 'mpn', 'is_primary', 'level', 'priority', 'condition', 'review_note',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
        'priority' => 'integer',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(BomAlternateGroup::class, 'group_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Erp\Models\MasterData\Material::class, 'material_id');
    }

    public function levelLabel(): string
    {
        return self::LEVELS[$this->level] ?? (string) $this->level;
    }
}
