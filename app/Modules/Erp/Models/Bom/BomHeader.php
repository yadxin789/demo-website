<?php

namespace App\Modules\Erp\Models\Bom;

use App\Modules\Erp\Models\MasterData\Material;
use App\Modules\Erp\Models\Organization\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * BOM 工程（一个产品的一份 BOM，按版本演进）。
 *
 * 与 1.0 的差别：多了责任工程师、目标产量、校验和、生效区间与归档时间，
 * 明细由 bom_lines 的六类子表承载（category = electronic/plastic/...）。
 */
class BomHeader extends \App\Modules\Erp\Models\BaseModel
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_REVIEW = 'review';

    public const STATUS_RELEASED = 'approved';

    public const STATUS_ARCHIVED = 'archived';

    public const STATUS_OBSOLETE = 'obsolete';

    protected $fillable = [
        'bom_code', 'product_material_id', 'version', 'status', 'name', 'owner_id',
        'target_qty', 'validated_at', 'checksum', 'effective_from', 'effective_to', 'archived_at',
        'effective_date', 'remark', 'created_by', 'approved_by', 'approved_at',
    ];

    protected $casts = [
        'effective_date' => 'date',
        'effective_from' => 'date',
        'effective_to' => 'date',
        'approved_at' => 'datetime',
        'validated_at' => 'datetime',
        'archived_at' => 'datetime',
        'target_qty' => 'float',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(BomLine::class, 'bom_header_id')->orderBy('line_no')->orderBy('id');
    }

    public function items(): HasMany
    {
        return $this->lines();
    }

    public function itemsOf(string $category)
    {
        return $this->lines()->where('category', $category);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'product_material_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function ecns(): HasMany
    {
        return $this->hasMany(BomEcnRecord::class, 'bom_header_id')->orderByDesc('id');
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(BomSnapshot::class, 'bom_header_id')->orderByDesc('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(BomDocument::class, 'bom_header_id');
    }

    public function alternateGroups(): HasMany
    {
        return $this->hasMany(BomAlternateGroup::class, 'bom_header_id');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => '草稿',
            self::STATUS_REVIEW => '评审中',
            self::STATUS_RELEASED => '已发布',
            self::STATUS_ARCHIVED => '已归档',
            self::STATUS_OBSOLETE => '已作废',
            default => (string) $this->status,
        };
    }

    public function statusBadge(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'secondary',
            self::STATUS_REVIEW => 'warning text-dark',
            self::STATUS_RELEASED => 'success',
            default => 'light text-muted',
        };
    }

    /** 已发布 / 已归档的工程只读（新版本由 ECN 升版后回到草稿）。 */
    public function isLocked(): bool
    {
        return in_array($this->status, [self::STATUS_RELEASED, self::STATUS_ARCHIVED, self::STATUS_OBSOLETE], true);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_REVIEW], true);
    }

    public function productLabel(): string
    {
        $product = $this->product;

        return trim(($product->material_code ?? '') . ' ' . ($product->name ?? '')) ?: $this->bom_code;
    }
}
