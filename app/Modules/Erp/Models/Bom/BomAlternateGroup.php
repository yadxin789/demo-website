<?php

namespace App\Modules\Erp\Models\Bom;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 替代料组：一个主物料 + 若干备料，按优先级取用。 */
class BomAlternateGroup extends \App\Modules\Erp\Models\BaseModel
{
    protected $fillable = ['bom_header_id', 'material_id', 'title', 'note'];

    public function items(): HasMany
    {
        return $this->hasMany(BomAlternateItem::class, 'group_id')->orderBy('priority');
    }

    public function header(): BelongsTo
    {
        return $this->belongsTo(BomHeader::class, 'bom_header_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Erp\Models\MasterData\Material::class, 'material_id');
    }

    public function primary(): HasMany
    {
        return $this->items()->where('is_primary', true);
    }
}
