<?php

namespace App\Modules\Erp\Services\Bom;

use App\Modules\Erp\Models\Bom\BomHeader;
use App\Modules\Erp\Models\Bom\BomLine;
use App\Modules\Erp\Models\Bom\BomQuoteTier;

/**
 * 成本核算：需求量 → 阶梯价匹配 → 行成本 → 整机成本 → 层级上卷。
 *
 * 口径：
 *  - 缺价不计 0：没有匹配到报价的行单列计数，总价里跳过；
 *  - 目标数量低于最小起订量时按最低档价计，并标记 below_moq；
 *  - 行级单价（手工填的）优先于阶梯价。
 */
class BomCostService
{
    /**
     * @return array{unit_price: ?float, qty: float, amount: ?float, missing: bool, below_moq: bool, excluded: bool}
     */
    public function lineCost(BomLine $line, float $targetQty = 1.0): array
    {
        $qty = $line->requiredQuantity($targetQty);

        if ($line->hasFlag(BomLine::FLAG_EXCLUDE_COST)) {
            return ['unit_price' => 0.0, 'qty' => $qty, 'amount' => 0.0, 'missing' => false, 'below_moq' => false, 'excluded' => true];
        }

        $price = $line->effectiveUnitPrice($qty);

        if ($price === null) {
            return ['unit_price' => null, 'qty' => $qty, 'amount' => null, 'missing' => true, 'below_moq' => false, 'excluded' => false];
        }

        $belowMoq = false;
        if ($line->material_id) {
            $minMoq = (float) BomQuoteTier::query()->where('material_id', $line->material_id)->min('moq');
            $belowMoq = $minMoq > 0 && $qty < $minMoq;
        }

        return [
            'unit_price' => round($price, 6),
            'qty' => $qty,
            'amount' => round($qty * $price, 4),
            'missing' => false,
            'below_moq' => $belowMoq,
            'excluded' => false,
        ];
    }

    /**
     * @return array{lines: array<int,array>, total: float, missing: int, below_moq: int, by_category: array<string,float>, count: int}
     */
    public function total(BomHeader $header, ?float $targetQty = null): array
    {
        $target = $targetQty ?? (float) ($header->target_qty ?: 1);
        $lines = $header->lines()->with('material')->get();

        $result = ['lines' => [], 'total' => 0.0, 'missing' => 0, 'below_moq' => 0, 'by_category' => [], 'count' => $lines->count()];

        foreach ($lines as $line) {
            $cost = $this->lineCost($line, $target);
            $result['lines'][$line->id] = $cost;

            if ($cost['missing']) {
                $result['missing']++;
                continue;
            }

            $result['total'] += (float) $cost['amount'];
            $category = $line->category ?: 'electronic';
            $result['by_category'][$category] = round(($result['by_category'][$category] ?? 0) + (float) $cost['amount'], 4);

            if ($cost['below_moq']) {
                $result['below_moq']++;
            }
        }

        $result['total'] = round($result['total'], 4);

        return $result;
    }

    /**
     * 层级上卷：父条目自身成本 + 子条目（用量 × 子行成本），最多下钻 5 层。
     *
     * @return array<int,array{level:int, own:float, rolled:float, children:int}>
     */
    public function rollup(BomHeader $header, ?float $targetQty = null): array
    {
        $target = $targetQty ?? (float) ($header->target_qty ?: 1);
        $lines = $header->lines()->with('material')->get()->keyBy('id');
        $children = [];

        foreach ($lines as $line) {
            if ($line->parent_id && $lines->has($line->parent_id)) {
                $children[$line->parent_id][] = $line;
            }
        }

        $result = [];

        $walk = function (BomLine $line, int $depth = 1) use (&$walk, &$result, $children, $target): float {
            $own = (float) ($this->lineCost($line, $target)['amount'] ?? 0);
            $rolled = $own;
            $childCount = 0;

            foreach ($children[$line->id] ?? [] as $child) {
                if ($depth >= 5) {
                    break;
                }
                $rolled += $walk($child, $depth + 1) * (float) $child->qty_per;
                $childCount++;
            }

            $result[$line->id] = [
                'level' => $depth,
                'own' => round($own, 4),
                'rolled' => round($rolled, 4),
                'children' => count($children[$line->id] ?? []),
            ];

            return $rolled;
        };

        foreach ($lines as $line) {
            if (! $line->parent_id || ! $lines->has($line->parent_id)) {
                $walk($line, 1);
            }
        }

        return $result;
    }
}
