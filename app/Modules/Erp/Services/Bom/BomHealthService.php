<?php

namespace App\Modules\Erp\Services\Bom;

use App\Modules\Erp\Models\Bom\BomAlternateItem;
use App\Modules\Erp\Models\Bom\BomDocument;
use App\Modules\Erp\Models\Bom\BomHeader;
use App\Modules\Erp\Models\Bom\BomLine;
use App\Modules\Erp\Models\Bom\BomSetting;

/**
 * BOM 健康检查：把"缺价 / 未达 MOQ / 缺规格书 / 停用物料 / 位号冲突 / 替代无备注 / 未校验"
 * 集中列成问题清单，按 error / warn 两级排序，页面与导出共用同一份结果。
 */
class BomHealthService
{
    public function __construct(
        protected BomCostService $cost,
        protected BomDesignatorService $designators,
    ) {
    }

    /**
     * @return array<int, array{severity: string, category: string, message: string, line_no: ?int, line_id: ?int}>
     */
    public function check(BomHeader $header, ?float $targetQty = null): array
    {
        $issues = [];
        $target = $targetQty ?? (float) ($header->target_qty ?: 1);
        $lines = $header->lines()->with('material')->get();
        $cost = $this->cost->total($header, $target);
        $specEnabled = BomSetting::enabled('specs');

        foreach ($lines as $line) {
            $label = $line->line_no ? '第 ' . $line->line_no . ' 行' : '条目#' . $line->id;
            $materialLabel = $line->material->material_code ?? ($line->value ?: $label);
            $lineCost = $cost['lines'][$line->id] ?? [];

            if ((float) $line->qty_per <= 0) {
                $issues[] = $this->issue('error', '用量为零', "{$label}（{$materialLabel}）用量必须大于 0。", $line);
            }

            if (($lineCost['missing'] ?? false) === true) {
                $issues[] = $this->issue('error', '缺价', "{$label}（{$materialLabel}）没有可用阶梯报价，成本未计入总价。", $line);
            }

            if (($lineCost['below_moq'] ?? false) === true) {
                $issues[] = $this->issue('warn', '未达 MOQ', "{$label}（{$materialLabel}）需求量低于最小起订量，按最低档价计算。", $line);
            }

            if ($line->material && (int) $line->material->status !== 1) {
                $issues[] = $this->issue('error', '停用物料', "{$label}（{$materialLabel}）物料已停用，请确认是否改用替代料。", $line);
            }

            if ($specEnabled && $line->material_id) {
                $hasSpec = BomDocument::query()
                    ->where('material_id', $line->material_id)
                    ->where('category', 'spec')
                    ->where('is_void', false)
                    ->exists();

                if (! $hasSpec) {
                    $issues[] = $this->issue('warn', '缺规格书', "{$label}（{$materialLabel}）未归档规格书。", $line);
                }
            }
        }

        foreach ($this->designators->conflicts($header->id) as $designator => $rows) {
            $issues[] = [
                'severity' => 'error',
                'category' => '位号冲突',
                'message' => "位号 {$designator} 出现在多行：" . implode('、', $rows) . '。',
                'line_no' => null,
                'line_id' => null,
            ];
        }

        foreach (BomAlternateItem::query()
            ->where('level', BomAlternateItem::LEVEL_LIMITED)
            ->where(function ($query): void {
                $query->whereNull('condition')->orWhere('condition', '');
            })
            ->whereIn('group_id', $header->alternateGroups()->select('id'))
            ->get() as $alternate) {
            $issues[] = [
                'severity' => 'error',
                'category' => '替代缺条件',
                'message' => '有限替代 ' . ($alternate->mpn ?: $alternate->material->material_code ?? ('#' . $alternate->id)) . ' 未填写适用条件。',
                'line_no' => null,
                'line_id' => null,
            ];
        }

        if ($header->validated_at === null) {
            $issues[] = [
                'severity' => 'error',
                'category' => '未校验',
                'message' => 'BOM 尚未通过校验，不能发布。',
                'line_no' => null,
                'line_id' => null,
            ];
        }

        usort($issues, fn (array $a, array $b): int => [$a['severity'] === 'error' ? 0 : 1] <=> [$b['severity'] === 'error' ? 0 : 1]);

        return $issues;
    }

    /**
     * @param  array<int,array>  $issues
     * @return array{error:int, warn:int, total:int}
     */
    public function summary(array $issues): array
    {
        $error = count(array_filter($issues, fn (array $issue): bool => $issue['severity'] === 'error'));

        return ['error' => $error, 'warn' => count($issues) - $error, 'total' => count($issues)];
    }

    protected function issue(string $severity, string $category, string $message, ?BomLine $line): array
    {
        return [
            'severity' => $severity,
            'category' => $category,
            'message' => $message,
            'line_no' => $line?->line_no,
            'line_id' => $line?->id,
        ];
    }
}
