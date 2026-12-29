<?php

namespace App\Modules\Erp\Models\Bom;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 只读版本快照：清单 + 成本 + ECN 一并留档，带校验和与内容指纹。 */
class BomSnapshot extends \App\Modules\Erp\Models\BaseModel
{
    protected $fillable = [
        'bom_header_id', 'version', 'checksum', 'items_hash', 'meta', 'is_readonly', 'created_by',
    ];

    protected $casts = [
        'meta' => 'array',
        'is_readonly' => 'boolean',
    ];

    public function header(): BelongsTo
    {
        return $this->belongsTo(BomHeader::class, 'bom_header_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Erp\Models\Organization\User::class, 'created_by');
    }

    public function items(): array
    {
        return (array) ($this->meta['items'] ?? []);
    }

    public function categoryCount(string $category): int
    {
        return collect($this->items())->where('category', $category)->count();
    }
}
