<?php

namespace App\Modules\Erp\Services\Bom;

use App\Modules\Erp\Models\Bom\BomHeader;
use App\Modules\Erp\Models\Bom\BomSnapshot;
use App\Modules\Erp\Services\Bom\BomSnapshotService;

/**
 * 版本差异对比：新增 / 删除 / 参数变更 / 成本变化，四组结果直接喂给三色表格。
 *
 * 支持 快照↔快照、快照↔当前；不依赖数据库差异视图，纯按条目 ID 对齐。
 */
class BomCompareService
{
    public const COMPARE_FIELDS = [
        'material_id' => '物料',
        'designators' => '位号',
        'quantity' => '用量',
        'loss_rate' => '损耗率',
        'unit_price' => '单价',
        'category' => '所属子表',
        'flags' => '属性标记',
        'notes' => '备注',
    ];

    public function __construct(
        protected BomSnapshotService $snapshots,
        protected BomCostService $cost,
    ) {
    }

    /**
     * @return array{added: array, removed: array, changed: array, cost_changed: array, totals: array}
     */
    public function compare(BomSnapshot $from, BomSnapshot|BomHeader $to): array
    {
        $before = collect($from->items())->keyBy('id');
        $afterItems = $to instanceof BomSnapshot ? $to->items() : $this->headerItems($to);
        $after = collect($afterItems)->keyBy('id');

        $added = $after->diffKeys($before)->values()->all();
        $removed = $before->diffKeys($after)->values()->all();
        $changed = [];
        $costChanged = [];

        foreach ($after as $id => $item) {
            $old = $before->get($id);
            if (! $old) {
                continue;
            }

            foreach (array_keys(self::COMPARE_FIELDS) as $field) {
                $fromValue = $old[$field] ?? null;
                $toValue = $item[$field] ?? null;

                if (is_array($fromValue) || is_array($toValue)) {
                    $same = json_encode($fromValue) === json_encode($toValue);
                } else {
                    $same = (string) $fromValue === (string) $toValue;
                }

                if (! $same) {
                    $changed[] = [
                        'item_id' => $id,
                        'line_no' => $item['line_no'] ?? null,
                        'designators' => $item['designators'] ?? [],
                        'field' => self::COMPARE_FIELDS[$field],
                        'from' => $fromValue,
                        'to' => $toValue,
                        'item' => $item,
                    ];
                }
            }

            if ((string) ($old['unit_price'] ?? '') !== (string) ($item['unit_price'] ?? '')) {
                $costChanged[] = [
                    'item_id' => $id,
                    'line_no' => $item['line_no'] ?? null,
                    'designators' => $item['designators'] ?? [],
                    'from' => $old['unit_price'] ?? null,
                    'to' => $item['unit_price'] ?? null,
                    'item' => $item,
                ];
            }
        }

        return [
            'added' => $added,
            'removed' => $removed,
            'changed' => $changed,
            'cost_changed' => $costChanged,
            'totals' => [
                'from' => (float) ($from->meta['cost']['total'] ?? 0),
                'to' => $to instanceof BomSnapshot
                    ? (float) ($to->meta['cost']['total'] ?? 0)
                    : $this->cost->total($to)['total'],
            ],
        ];
    }

    /** 当前工程按快照同构的行数组。 */
    public function headerItems(BomHeader $header): array
    {
        $target = (float) ($header->target_qty ?: 1);
        $cost = $this->cost->total($header, $target);

        return $header->lines()->with('material')->get()->map(function ($line) use ($cost, $target): array {
            $lineCost = $cost['lines'][$line->id] ?? [];

            return [
                'id' => $line->id,
                'line_no' => $line->line_no,
                'category' => $line->category,
                'material_id' => $line->material_id,
                'part_number' => $line->material->material_code ?? null,
                'name' => $line->material->name ?? ($line->attrs['name'] ?? null),
                'designators' => $line->designators ?? [],
                'quantity' => (float) $line->qty_per,
                'loss_rate' => (float) $line->loss_rate,
                'unit_price' => $lineCost['unit_price'] ?? null,
                'amount' => $lineCost['amount'] ?? null,
                'flags' => $line->flags ?? [],
                'notes' => $line->notes,
            ];
        })->all();
    }

    public function diffLabel(int $count): string
    {
        return $count > 0 ? (string) $count : '0';
    }
}
