<?php

namespace App\Modules\Erp\Services\Bom;

use App\Modules\Erp\Models\Bom\BomHeader;
use App\Modules\Erp\Models\Bom\BomSnapshot;
use Illuminate\Support\Facades\DB;

/**
 * 版本快照：把当前清单、成本与 ECN 一次性写成只读 JSON，带工程校验和与内容指纹。
 * 指纹用来判断快照自身有没有被改过；校验和用来判断"当前 BOM 是否仍等于该快照"。
 */
class BomSnapshotService
{
    public function __construct(
        protected BomProjectService $projects,
        protected BomCostService $cost,
    ) {
    }

    public function create(BomHeader $header, ?string $version = null, ?array $extraMeta = null): BomSnapshot
    {
        $target = (float) ($header->target_qty ?: 1);
        $lines = $header->lines()->with('material')->get();
        $cost = $this->cost->total($header, $target);

        $rows = $lines->map(function ($line) use ($cost, $target): array {
            $lineCost = $cost['lines'][$line->id] ?? ['unit_price' => null, 'amount' => null, 'qty' => $line->requiredQuantity($target)];

            return [
                'id' => $line->id,
                'line_no' => $line->line_no,
                'category' => $line->category,
                'subcategory' => $line->subcategory,
                'parent_id' => $line->parent_id,
                'level' => $line->level,
                'path' => $line->path,
                'material_id' => $line->material_id,
                'part_number' => $line->material->material_code ?? null,
                'name' => $line->material->name ?? ($line->attrs['name'] ?? null),
                'value' => $line->value,
                'footprint' => $line->footprint,
                'spec' => $line->spec,
                'designators' => $line->designators ?? [],
                'quantity' => (float) $line->qty_per,
                'unit' => $line->unit,
                'loss_rate' => (float) $line->loss_rate,
                'setup_quantity' => (float) $line->setup_quantity,
                'rounding_multiple' => (float) $line->rounding_multiple,
                'piece_count' => $line->piece_count,
                'required_quantity' => $lineCost['qty'] ?? null,
                'unit_price' => $lineCost['unit_price'],
                'amount' => $lineCost['amount'],
                'flags' => $line->flags ?? [],
                'attrs' => $line->attrs ?? [],
                'notes' => $line->notes,
            ];
        })->all();

        $meta = [
            'project' => [
                'id' => $header->id,
                'code' => $header->bom_code,
                'name' => $header->name,
                'version' => $header->version,
                'target_qty' => $target,
                'product' => $header->productLabel(),
            ],
            'items' => $rows,
            'items_checksum' => $this->itemsHash($rows),
            'cost' => ['total' => $cost['total'], 'missing' => $cost['missing'], 'by_category' => $cost['by_category']],
            'ecns' => $header->ecns()->get(['id', 'code', 'change_type', 'status', 'affected_version'])->toArray(),
        ];

        if ($extraMeta) {
            $meta = array_merge($meta, $extraMeta);
        }

        return BomSnapshot::create([
            'bom_header_id' => $header->id,
            'version' => $version ?: ((string) $header->version . '-' . now()->format('YmdHis')),
            'checksum' => $this->projects->checksum($header),
            'items_hash' => $meta['items_checksum'],
            'meta' => $meta,
            'is_readonly' => true,
            'created_by' => auth()->id(),
        ]);
    }

    /**
     * 快照内容自身指纹（检测 meta 是否被篡改）。
     *
     * @param  array<int,array<string,mixed>>  $items
     */
    public function itemsHash(array $items): string
    {
        $normalized = array_map(function (array $row): array {
            ksort($row);

            return $row;
        }, $items);

        usort($normalized, fn (array $a, array $b): int => ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0)));

        return hash('sha256', json_encode($normalized, JSON_UNESCAPED_UNICODE));
    }

    public function verifyIntegrity(BomSnapshot $snapshot): bool
    {
        $stored = (string) $snapshot->items_hash;

        if ($stored === '') {
            return true;
        }

        return hash_equals($stored, $this->itemsHash($snapshot->items()));
    }

    /** 当前 BOM 是否仍等于该快照（等于说明没发过变更）。 */
    public function matchesCurrent(BomSnapshot $snapshot): bool
    {
        $header = $snapshot->header;

        return $header !== null && hash_equals((string) $snapshot->checksum, $this->projects->checksum($header));
    }

    public function latest(BomHeader $header): ?BomSnapshot
    {
        return BomSnapshot::query()->where('bom_header_id', $header->id)->orderByDesc('id')->first();
    }

    /** 生效快照只回写生效区间，不动机清单（快照仍只读）。 */
    public function stampEffective(BomSnapshot $snapshot, ?string $from, ?string $to = null): void
    {
        DB::transaction(function () use ($snapshot, $from, $to): void {
            $meta = $snapshot->meta ?? [];
            if ($from) {
                $meta['effective_from'] = $from;
            }
            if ($to) {
                $meta['effective_to'] = $to;
            }
            $snapshot->meta = $meta;
            $snapshot->save();
        });
    }
}
