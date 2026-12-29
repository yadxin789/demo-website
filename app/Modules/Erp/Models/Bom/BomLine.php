<?php

namespace App\Modules\Erp\Models\Bom;

use App\Modules\Erp\Models\MasterData\Material;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * BOM 条目：一行归属六类子表之一。
 *
 * 兼容 1.0 的列（qty_per / ref_des / loss_rate）仍然是数量与位号的落库位置，
 * 新增的 designators/attrs 只是同一份数据的结构化视图，MRP/工单不受影响。
 */
class BomLine extends \App\Modules\Erp\Models\BaseModel
{
    public const CATEGORIES = [
        'electronic' => '电子料',
        'plastic' => '塑胶料',
        'hardware' => '五金料',
        'assembly' => '部件料',
        'auxiliary' => '辅料',
        'packaging' => '包装料',
    ];

    public const FLAG_OPTIONAL = 'optional';

    public const FLAG_CONSUMABLE = 'consumable';

    public const FLAG_INHERITED = 'inherited';

    public const FLAG_EXCLUDE_COST = 'exclude_from_cost';

    public const FLAG_HIDE_IN_QUOTE = 'hide_in_quote';

    public const FLAGS = [
        self::FLAG_OPTIONAL => '可选件',
        self::FLAG_CONSUMABLE => '耗材',
        self::FLAG_INHERITED => '继承子级',
        self::FLAG_EXCLUDE_COST => '不计成本',
        self::FLAG_HIDE_IN_QUOTE => '询价隐藏',
    ];

    protected $fillable = [
        'bom_header_id', 'parent_material_id', 'material_id', 'qty_per',
        'unit', 'ref_des', 'loss_rate', 'is_alternative', 'sort_order',
        'category', 'subcategory', 'parent_id', 'level', 'path', 'line_no',
        'designators', 'attrs', 'value', 'footprint', 'spec', 'datasheet',
        'device_type', 'library_ref', 'sheet_name', 'side', 'mount_type',
        'alt_mpn', 'supplier2', 'spn2', 'unit_price', 'source_tool', 'flags',
        'is_critical', 'setup_quantity', 'rounding_multiple', 'piece_count', 'notes',
    ];

    protected $casts = [
        'qty_per' => 'float',
        'loss_rate' => 'float',
        'is_alternative' => 'integer',
        'sort_order' => 'integer',
        'designators' => 'array',
        'attrs' => 'array',
        'flags' => 'array',
        'unit_price' => 'float',
        'is_critical' => 'boolean',
        'setup_quantity' => 'float',
        'rounding_multiple' => 'float',
        'piece_count' => 'float',
        'level' => 'integer',
        'line_no' => 'integer',
    ];

    public function bomHeader(): BelongsTo
    {
        return $this->belongsTo(BomHeader::class, 'bom_header_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'material_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('id');
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? (string) $this->category;
    }

    public function hasFlag(string $flag): bool
    {
        return in_array($flag, $this->flags ?? [], true);
    }

    /** 位号展示：数组或历史逗号串都兼容。 */
    public function designatorText(): string
    {
        $values = $this->designators;

        if (is_array($values) && $values !== []) {
            return implode(',', $values);
        }

        return (string) ($this->ref_des ?? '');
    }

    /**
     * 需求量 = ceil((用量 × 目标数量 × (1+损耗) + 准备量) / 取整倍数) × 取整倍数，再按裁切件数取整。
     */
    public function requiredQuantity(float $targetQty = 1.0): float
    {
        $base = (float) $this->qty_per * $targetQty * (1 + ((float) $this->loss_rate / 100));
        $base += (float) $this->setup_quantity;

        $step = (float) $this->rounding_multiple > 0 ? (float) $this->rounding_multiple : 1.0;
        $rounded = ceil($base / $step) * $step;

        if ((float) $this->piece_count > 0) {
            $rounded = ceil($rounded / (float) $this->piece_count) * (float) $this->piece_count;
        }

        return round($rounded, 4);
    }

    /** 行级单价优先；否则按需求量匹配阶梯价；都取不到返回 null（缺价，不按 0 计）。 */
    public function effectiveUnitPrice(?float $requiredQty = null): ?float
    {
        if ($this->unit_price !== null && (float) $this->unit_price > 0) {
            return (float) $this->unit_price;
        }

        if (! $this->material_id) {
            return null;
        }

        $qty = $requiredQty ?? $this->requiredQuantity();
        $tier = BomQuoteTier::query()
            ->where('material_id', $this->material_id)
            ->where('moq', '<=', max(1, $qty))
            ->orderByDesc('moq')
            ->orderByDesc('id')
            ->first();

        return $tier ? (float) $tier->unit_price : null;
    }

    public function amount(float $targetQty = 1.0): ?float
    {
        $qty = $this->requiredQuantity($targetQty);
        $price = $this->effectiveUnitPrice($qty);

        return $price === null ? null : round($qty * $price, 4);
    }

    /** 六类子表统一取值入口：行上字段优先，回落物料主数据。 */
    public function columnValue(string $key, ?float $targetQty = null): mixed
    {
        $attrs = $this->attrs ?? [];
        $material = $this->material;

        return match ($key) {
            'part_number' => $material->material_code ?? null,
            'name' => $attrs['name'] ?? $material->name ?? null,
            'material' => $attrs['material'] ?? null,
            'value' => $this->value ?: ($attrs['value'] ?? $material->name ?? null),
            'footprint' => $this->footprint ?: ($attrs['footprint'] ?? $material->package ?? null),
            'spec' => $this->spec ?: ($attrs['spec'] ?? $material->spec ?? null),
            'datasheet' => $this->datasheet ?: ($attrs['datasheet'] ?? null),
            'designator' => $this->designatorText(),
            'quantity' => (float) $this->qty_per,
            'unit' => $this->unit,
            'category' => $this->categoryLabel(),
            'amount' => $this->amount($targetQty ?? 1.0),
            default => $attrs[$key] ?? $this->getAttribute($key),
        };
    }
}
