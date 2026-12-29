<?php

namespace App\Modules\Erp\Services\Bom;

use App\Modules\Erp\Models\Bom\BomHeader;
use App\Modules\Erp\Models\Bom\BomLine;
use App\Modules\Erp\Models\MasterData\Material;
use App\Modules\Erp\Support\BomCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * BOM 工程与条目：建工程、加/改/删行、重排行号、校验和、校验与发布归档。
 *
 * 硬规则：
 *  - 已发布/已归档工程只读，改结构必须走 ECN（生效后自动升版并回到草稿）；
 *  - 任何条目变化都会清掉 validated_at 与 checksum，必须重新校验才能发布；
 *  - 行号在同一工程内连续，位号在同工程同层级唯一。
 */
class BomProjectService
{
    public function __construct(
        protected BomDesignatorService $designators,
    ) {
    }

    public function create(array $data): BomHeader
    {
        $product = Material::query()->findOrFail((int) $data['product_material_id']);
        $version = $data['version'] ?? 'V1.0';
        $code = $data['bom_code'] ?? null;

        if (! $code) {
            $base = 'BOM-' . $product->material_code;
            $code = $base . '-' . $version;
            $suffix = 2;
            while (BomHeader::query()->where('bom_code', $code)->exists()) {
                $code = $base . '-' . $version . '-' . $suffix;
                $suffix++;
            }
        }

        return BomHeader::create([
            'bom_code' => $code,
            'product_material_id' => $product->id,
            'version' => $version,
            'status' => BomHeader::STATUS_DRAFT,
            'name' => $data['name'] ?? ($product->name . ' BOM'),
            'owner_id' => $data['owner_id'] ?? auth()->id(),
            'target_qty' => $data['target_qty'] ?? 1,
            'effective_from' => $data['effective_from'] ?? null,
            'remark' => $data['remark'] ?? null,
            'created_by' => auth()->id() ?? 0,
        ]);
    }

    public function updateHeader(BomHeader $header, array $data): BomHeader
    {
        $header->fill([
            'name' => $data['name'] ?? $header->name,
            'owner_id' => $data['owner_id'] ?? $header->owner_id,
            'target_qty' => $data['target_qty'] ?? $header->target_qty,
            'effective_from' => $data['effective_from'] ?? $header->effective_from,
            'remark' => $data['remark'] ?? $header->remark,
        ])->save();

        return $header;
    }

    /**
     * 新增条目：数量、位号、扩展列都从表单来；分类猜不到时用所选大类的中类默认。
     */
    public function addLine(BomHeader $header, array $data): BomLine
    {
        $this->assertEditable($header);

        $category = $data['category'] ?? 'electronic';
        if (! isset(BomCatalog::CATEGORY_LABELS[$category])) {
            throw new RuntimeException('未知的 BOM 子表：' . $category);
        }

        $material = ! empty($data['material_id']) ? Material::query()->find((int) $data['material_id']) : null;

        $designatorCheck = $this->designators->validate(
            $data['designator'] ?? null,
            $header->id,
            ! empty($data['parent_id']) ? (int) $data['parent_id'] : null
        );
        if (! $designatorCheck['valid']) {
            throw new RuntimeException(implode('；', $designatorCheck['errors']));
        }

        [$core, $attrs] = $this->splitFields($category, $data, $material);

        $subcategory = $data['subcategory'] ?? BomCatalog::classify(
            $category,
            $core['value'] ?? ($attrs['name'] ?? $material->name ?? null),
            $core['spec'] ?? null,
            $core['footprint'] ?? null,
            $attrs['mpn'] ?? null
        ) ?? (BomCatalog::MAJOR_BY_CATEGORY[$category] . '/01');

        $parent = ! empty($data['parent_id']) ? BomLine::query()->find((int) $data['parent_id']) : null;

        $line = BomLine::create(array_merge($core, [
            'bom_header_id' => $header->id,
            'category' => $category,
            'subcategory' => $subcategory,
            'parent_id' => $parent?->id,
            'level' => $parent ? ((int) $parent->level + 1) : 1,
            'path' => $parent ? $parent->path . '/' . ($parent->line_no ?: $parent->id) : null,
            'material_id' => $material?->id,
            'parent_material_id' => $parent?->material_id ?? $header->product_material_id,
            'ref_des' => implode(',', $designatorCheck['normalized']),
            'line_no' => $this->nextLineNo($header),
            'sort_order' => $this->nextSortOrder($header),
            'attrs' => $attrs,
            'flags' => array_values(array_intersect((array) ($data['flags'] ?? []), array_keys(BomLine::FLAGS))),
            'is_critical' => ! empty($data['is_critical']),
        ]));

        $this->touch($header);

        return $line;
    }

    public function updateLine(BomLine $line, array $data): BomLine
    {
        $header = $line->bomHeader;
        $this->assertEditable($header);

        $category = $data['category'] ?? $line->category;
        $material = array_key_exists('material_id', $data) && $data['material_id']
            ? Material::query()->find((int) $data['material_id'])
            : $line->material;

        $designatorCheck = $this->designators->validate(
            $data['designator'] ?? $line->designatorText(),
            $line->bom_header_id,
            $line->parent_id,
            $line->id
        );
        if (! $designatorCheck['valid']) {
            throw new RuntimeException(implode('；', $designatorCheck['errors']));
        }

        [$core, $attrs] = $this->splitFields($category, $data, $material, $line);

        $line->fill(array_merge($core, [
            'category' => $category,
            'subcategory' => $data['subcategory'] ?? $line->subcategory,
            'material_id' => $material?->id,
            'ref_des' => implode(',', $designatorCheck['normalized']),
            'attrs' => $attrs,
            'flags' => array_key_exists('flags', $data)
                ? array_values(array_intersect((array) $data['flags'], array_keys(BomLine::FLAGS)))
                : ($line->flags ?? []),
            'is_critical' => array_key_exists('is_critical', $data) ? (bool) $data['is_critical'] : $line->is_critical,
        ]))->save();

        $this->touch($header);

        return $line;
    }

    public function deleteLine(BomLine $line): void
    {
        $header = $line->bomHeader;
        $this->assertEditable($header);

        DB::transaction(function () use ($line, $header): void {
            BomLine::query()->where('parent_id', $line->id)->update(['parent_id' => $line->parent_id]);
            $line->delete();
            $this->renumber($header);
            $this->touch($header);
        });
    }

    /** 行号重排：按 sort_order/id 从 1 开始连续编号。 */
    public function renumber(BomHeader $header): void
    {
        $lines = BomLine::query()->where('bom_header_id', $header->id)
            ->orderBy('sort_order')->orderBy('id')->get();

        foreach ($lines as $index => $line) {
            if ((int) $line->line_no !== $index + 1) {
                $line->line_no = $index + 1;
                $line->saveQuietly();
            }
        }
    }

    /** 工程量指纹：条目关键字段规范化后 sha256（成本、时间戳不参与）。 */
    public function checksum(BomHeader $header): string
    {
        $rows = BomLine::query()->where('bom_header_id', $header->id)
            ->orderBy('sort_order')->orderBy('id')
            ->get(['category', 'subcategory', 'material_id', 'designators', 'qty_per', 'unit', 'loss_rate', 'setup_quantity', 'rounding_multiple', 'piece_count', 'unit_price', 'attrs', 'flags'])
            ->map(function (BomLine $line): array {
                $row = $line->toArray();
                if (is_array($row['designators'] ?? null)) {
                    sort($row['designators']);
                }
                $row['attrs'] = $this->stableAttrs($row['attrs'] ?? []);

                return $row;
            })
            ->all();

        return hash('sha256', json_encode($rows, JSON_UNESCAPED_UNICODE));
    }

    /** 校验：结构完整性 + 位号唯一 + 物料必须存在；通过则写 validated_at 与 checksum。 */
    public function validate(BomHeader $header): array
    {
        $errors = [];
        $lines = $header->lines()->with('material')->get();

        if ($lines->isEmpty()) {
            $errors[] = 'BOM 没有任何条目，不能校验通过。';
        }

        foreach ($lines as $line) {
            $label = $line->line_no ? '第 ' . $line->line_no . ' 行' : '条目#' . $line->id;

            if ((float) $line->qty_per <= 0) {
                $errors[] = "{$label} 用量必须大于 0。";
            }

            if ($line->category === 'electronic' && ! $line->material_id) {
                $errors[] = "{$label} 电子料必须绑定内部料号。";
            }

            $check = $this->designators->validate($line->designators ?: $line->ref_des, $line->bom_header_id, $line->parent_id, $line->id);
            foreach ($check['errors'] as $error) {
                $errors[] = "{$label}：{$error}";
            }
        }

        if ($errors === []) {
            $header->forceFill([
                'validated_at' => now(),
                'checksum' => $this->checksum($header),
            ])->save();
        } else {
            $header->forceFill(['validated_at' => null, 'checksum' => null])->save();
        }

        return $errors;
    }

    public function release(BomHeader $header): void
    {
        if ($header->validated_at === null) {
            throw new RuntimeException('BOM 尚未通过校验，不能发布。');
        }

        if (! hash_equals((string) $header->checksum, $this->checksum($header))) {
            throw new RuntimeException('BOM 在发布前被改动过，请重新校验。');
        }

        $header->forceFill([
            'status' => BomHeader::STATUS_RELEASED,
            'approved_by' => auth()->id(),
            'approved_at' => now(),
            'effective_date' => $header->effective_from ?: now()->toDateString(),
        ])->save();
    }

    public function submitReview(BomHeader $header): void
    {
        $this->assertEditable($header);
        $header->forceFill(['status' => BomHeader::STATUS_REVIEW])->save();
    }

    public function reopen(BomHeader $header): void
    {
        if ($header->status !== BomHeader::STATUS_RELEASED) {
            throw new RuntimeException('只有已发布工程可以退回修改。');
        }

        $header->forceFill(['status' => BomHeader::STATUS_DRAFT, 'validated_at' => null, 'checksum' => null])->save();
    }

    public function archive(BomHeader $header): void
    {
        $header->forceFill([
            'status' => BomHeader::STATUS_ARCHIVED,
            'archived_at' => now(),
            'effective_to' => $header->effective_to ?: now()->toDateString(),
        ])->save();
    }

    /** 条目变化后清校验状态（除非正在校验过程中）。 */
    public function touch(BomHeader $header): void
    {
        $header->forceFill(['validated_at' => null, 'checksum' => null, 'updated_at' => now()])->saveQuietly();
    }

    public function assertEditable(BomHeader $header): void
    {
        if ($header->isLocked()) {
            throw new RuntimeException('工程已' . $header->statusLabel() . '，请通过 ECN 变更后升版修改。');
        }
    }

    public function stats(BomHeader $header): array
    {
        $lines = BomLine::query()->where('bom_header_id', $header->id)->get();
        $counts = BomCatalog::categoryCounts($lines);
        $cost = app(BomCostService::class)->total($header);

        return [
            'counts' => $counts,
            'total' => $lines->count(),
            'subtotal' => $cost['total'],
            'missing' => $cost['missing'],
            'weight' => round((float) $lines->sum(fn (BomLine $line): float => (float) ($line->attrs['weight'] ?? 0) * (float) $line->qty_per), 2),
        ];
    }

    protected function nextLineNo(BomHeader $header): int
    {
        return (int) BomLine::query()->where('bom_header_id', $header->id)->max('line_no') + 1;
    }

    protected function nextSortOrder(BomHeader $header): int
    {
        return (int) BomLine::query()->where('bom_header_id', $header->id)->max('sort_order') + 1;
    }

    /**
     * 表单字段 → bom_lines 列 + attrs。
     *
     * @return array{0: array<string,mixed>, 1: array<string,mixed>}
     */
    protected function splitFields(string $category, array $data, ?Material $material, ?BomLine $existing = null): array
    {
        $attrs = $existing?->attrs ?? [];
        $core = [];

        $coreMap = [
            'designator' => null,
            'value' => 'value',
            'footprint' => 'footprint',
            'spec' => 'spec',
            'datasheet' => 'datasheet',
            'device_type' => 'device_type',
            'library_ref' => 'library_ref',
            'sheet_name' => 'sheet_name',
            'mount_type' => 'mount_type',
            'side' => 'side',
            'alt_mpn' => 'alt_mpn',
            'supplier2' => 'supplier2',
            'spn2' => 'spn2',
            'source_tool' => 'source_tool',
            'notes' => 'notes',
        ];

        foreach ($coreMap as $key => $column) {
            if ($column !== null && array_key_exists($key, $data)) {
                $core[$column] = $data[$key] === '' ? null : $data[$key];
            }
        }

        foreach (['quantity' => 'qty_per', 'unit' => 'unit', 'unit_price' => 'unit_price'] as $key => $column) {
            if (array_key_exists($key, $data)) {
                $core[$column] = $data[$key] === '' || $data[$key] === null ? null : $data[$key];
            }
        }

        if (array_key_exists('loss_rate', $data)) {
            $core['loss_rate'] = (float) ($data['loss_rate'] ?: 0);
        }
        if (array_key_exists('setup_quantity', $data)) {
            $core['setup_quantity'] = (float) ($data['setup_quantity'] ?: 0);
        }
        if (array_key_exists('rounding_multiple', $data)) {
            $core['rounding_multiple'] = (float) ($data['rounding_multiple'] ?: 1);
        }
        if (array_key_exists('piece_count', $data)) {
            $core['piece_count'] = $data['piece_count'] === '' || $data['piece_count'] === null ? null : (float) $data['piece_count'];
        }

        // 未落列的表头字段统一进 attrs（塑胶/五金的材料、颜色、图号…）
        foreach (BomCatalog::fieldsFor($category) as $field) {
            $key = $field['key'];
            if (($field['source'] ?? '') !== 'attr') {
                continue;
            }
            if (array_key_exists($key, $data)) {
                $attrs[$key] = $data[$key] === '' ? null : $data[$key];
            }
        }

        if (array_key_exists('name', $data) && $material && $data['name'] !== $material->name) {
            $attrs['name'] = $data['name'];
        }

        if (! isset($core['qty_per']) && $existing === null) {
            $core['qty_per'] = 1;
        }
        if (! isset($core['unit']) && $existing === null) {
            $core['unit'] = $material->unit ?? 'PCS';
        }

        return [$core, $attrs];
    }

    protected function stableAttrs(array $attrs): array
    {
        ksort($attrs);

        return array_map(fn ($value) => is_array($value) ? $this->stableAttrs($value) : $value, $attrs);
    }

    /** 供列表页用的物料关键字检索（名称/料号/规格/MPN）。 */
    public function searchMaterials(string $keyword, int $limit = 20): array
    {
        $keyword = trim($keyword);
        if ($keyword === '') {
            return [];
        }

        return Material::query()
            ->where(function ($query) use ($keyword): void {
                $query->where('material_code', 'like', "%{$keyword}%")
                    ->orWhere('name', 'like', "%{$keyword}%")
                    ->orWhere('spec', 'like', "%{$keyword}%");
            })
            ->orderBy('material_code')
            ->limit($limit)
            ->get(['id', 'material_code', 'name', 'spec', 'unit', 'package'])
            ->map(fn (Material $material): array => [
                'id' => $material->id,
                'code' => $material->material_code,
                'name' => $material->name,
                'spec' => $material->spec,
                'unit' => $material->unit,
                'package' => $material->package,
                'label' => trim($material->material_code . ' · ' . Str::limit((string) $material->name, 24)),
            ])
            ->all();
    }
}
