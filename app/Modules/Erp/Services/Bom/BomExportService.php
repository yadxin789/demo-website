<?php

namespace App\Modules\Erp\Services\Bom;

use App\Modules\Erp\Models\Bom\BomHeader;
use App\Modules\Erp\Models\Bom\BomLine;
use App\Modules\Erp\Support\BomArrayExport;
use App\Modules\Erp\Support\BomCatalog;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 导出中心：六套模板共用一份数据装配，xlsx 走 Excel 包、csv 走流式输出。
 *
 *  - six_sheets  六类子表全量（一行一带子表标签）
 *  - quote       询价表（供应商/SPN/MOQ/单价，隐藏标记行自动跳过）
 *  - smt         SMT 贴片清单（只出电子料，带位号/装配面/贴装方式）
 *  - hierarchy   层级展开（层级缩进 + 父子关系）
 *  - cost        成本明细（需求量/单价/金额/占比）
 *  - health      健康清单（错误/警告两级）
 */
class BomExportService
{
    public function __construct(
        protected BomCostService $cost,
        protected BomHealthService $health,
        protected BomCompareService $compare,
    ) {
    }

    public function types(): array
    {
        return [
            'six_sheets' => ['label' => '六类子表全量', 'description' => '电子/塑胶/五金/部件/辅料/包装一张表，带子表标签与分类'],
            'quote' => ['label' => '询价表', 'description' => '按供应商汇总的询价清单，含 MOQ 与阶梯价，跳过"询价隐藏"行'],
            'smt' => ['label' => 'SMT 贴片清单', 'description' => '电子料位号、封装、装配面、贴装方式，可直接给产线'],
            'hierarchy' => ['label' => '层级展开', 'description' => '按父子层级缩进展开，便于核对装配关系'],
            'cost' => ['label' => '成本明细', 'description' => '目标产量下的需求量、单价、金额与分类小计'],
            'health' => ['label' => '健康清单', 'description' => '缺价、未达 MOQ、缺规格书、停用物料、位号冲突等问题'],
        ];
    }

    /** @return array{0: array<int,string>, 1: array<int,array<int,mixed>>} */
    public function rows(BomHeader $header, string $type): array
    {
        $target = (float) ($header->target_qty ?: 1);
        $lines = $header->lines()->with('material')->get();
        $costs = $this->cost->total($header, $target)['lines'];

        return match ($type) {
            'quote' => $this->quoteRows($lines, $costs),
            'smt' => $this->smtRows($lines, $costs),
            'hierarchy' => $this->hierarchyRows($lines, $costs),
            'cost' => $this->costRows($header, $lines, $costs),
            'health' => $this->healthRows($header),
            default => $this->sixSheetRows($lines, $costs),
        };
    }

    public function download(BomHeader $header, string $type, string $format = 'xlsx'): StreamedResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        [$headings, $rows] = $this->rows($header, $type);
        $base = Str::slug($header->bom_code . '-' . $type) ?: ('bom-' . $header->id . '-' . $type);
        $label = $this->types()[$type]['label'] ?? 'BOM';

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($headings, $rows): void {
                $handle = fopen('php://output', 'w');
                fwrite($handle, "\xEF\xBB\xBF");
                fputcsv($handle, $headings);
                foreach ($rows as $row) {
                    fputcsv($handle, $row);
                }
                fclose($handle);
            }, $base . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return Excel::download(new BomArrayExport($headings, $rows, $label), $base . '.xlsx');
    }

    protected function sixSheetRows($lines, array $costs): array
    {
        $headings = ['子表', '序号', '物料编码', '名称/规格', '位号', '数量', '单位', '损耗%', '准备量', '取整', '单价', '金额', '供应商', '备注'];

        $rows = [];
        foreach ($lines as $line) {
            $cost = $costs[$line->id] ?? [];
            $rows[] = [
                $line->categoryLabel(),
                $line->line_no,
                $line->material->material_code ?? '',
                $line->material->name ?? ($line->attrs['name'] ?? $line->value),
                $line->designatorText(),
                (float) $line->qty_per,
                $line->unit,
                (float) $line->loss_rate,
                (float) $line->setup_quantity,
                (float) $line->rounding_multiple,
                $cost['unit_price'] ?? '',
                $cost['amount'] ?? '',
                $line->material?->mpns->first()?->supplier?->name ?? '',
                $line->notes,
            ];
        }

        return [$headings, $rows];
    }

    protected function quoteRows($lines, array $costs): array
    {
        $headings = ['物料编码', '名称', '规格', '制造商料号', '供应商', '供应商料号', '需求量', 'MOQ', '单价', '币种', '交期备注'];

        $rows = [];
        foreach ($lines as $line) {
            if ($line->hasFlag(BomLine::FLAG_HIDE_IN_QUOTE)) {
                continue;
            }

            $tier = $line->material_id
                ? \App\Modules\Erp\Models\Bom\BomQuoteTier::query()->where('material_id', $line->material_id)->orderBy('moq')->first()
                : null;

            $cost = $costs[$line->id] ?? [];

            $rows[] = [
                $line->material->material_code ?? '',
                $line->material->name ?? ($line->attrs['name'] ?? $line->value),
                $line->spec ?: ($line->material->spec ?? ''),
                $line->material?->mpns->first()->mpn ?? ($line->attrs['mpn'] ?? ''),
                $line->material?->mpns->first()?->supplier?->name ?? '',
                $tier->spn ?? '',
                $cost['qty'] ?? $line->requiredQuantity(),
                $tier->moq ?? '',
                $cost['unit_price'] ?? '',
                $tier->currency ?? 'CNY',
                $line->notes,
            ];
        }

        return [$headings, $rows];
    }

    protected function smtRows($lines, array $costs): array
    {
        $headings = ['序号', '位号', '物料编码', '器件名称/值', '封装', '数量', '装配面', '贴装方式', '制造商料号', '备注'];

        $rows = [];
        foreach ($lines->where('category', 'electronic') as $line) {
            $rows[] = [
                $line->line_no,
                $line->designatorText(),
                $line->material->material_code ?? '',
                $line->value ?: ($line->material->name ?? ''),
                $line->footprint ?: ($line->material->package ?? ''),
                (float) $line->qty_per,
                $line->side ?: 'TOP',
                $line->mount_type ?: 'SMT',
                $line->material?->mpns->first()->mpn ?? ($line->attrs['mpn'] ?? ''),
                $line->notes,
            ];
        }

        return [$headings, $rows];
    }

    protected function hierarchyRows($lines, array $costs): array
    {
        $byId = $lines->keyBy('id');
        $children = [];
        foreach ($lines as $line) {
            if ($line->parent_id && $byId->has($line->parent_id)) {
                $children[$line->parent_id][] = $line;
            }
        }

        $headings = ['层级', '层级路径', '物料编码', '名称', '数量', '单位', '单价', '金额'];
        $rows = [];

        $walk = function (BomLine $line, int $depth) use (&$walk, &$rows, $children, $costs, $headings): void {
            $cost = $costs[$line->id] ?? [];
            $rows[] = [
                str_repeat('    ', $depth - 1) . $line->line_no,
                (string) $line->subcategory,
                $line->material->material_code ?? '',
                ($depth > 1 ? '└ ' : '') . ($line->material->name ?? ($line->attrs['name'] ?? $line->value)),
                (float) $line->qty_per,
                $line->unit,
                $cost['unit_price'] ?? '',
                $cost['amount'] ?? '',
            ];

            foreach ($children[$line->id] ?? [] as $child) {
                $walk($child, $depth + 1);
            }
        };

        foreach ($lines as $line) {
            if (! $line->parent_id || ! $byId->has($line->parent_id)) {
                $walk($line, 1);
            }
        }

        return [$headings, $rows];
    }

    protected function costRows(BomHeader $header, $lines, array $costs): array
    {
        $headings = ['子表', '序号', '物料编码', '名称', '需求量', '单位', '单价', '金额', '分类小计'];
        $total = $this->cost->total($header);
        $rows = [];

        foreach ($lines as $line) {
            $cost = $costs[$line->id] ?? [];
            $rows[] = [
                $line->categoryLabel(),
                $line->line_no,
                $line->material->material_code ?? '',
                $line->material->name ?? ($line->attrs['name'] ?? $line->value),
                $cost['qty'] ?? '',
                $line->unit,
                $cost['unit_price'] ?? '缺价',
                $cost['amount'] ?? '',
                $total['by_category'][$line->category] ?? 0,
            ];
        }

        $rows[] = ['合计', '', '', '', '', '', '', $total['total'], '缺价行 ' . $total['missing']];

        return [$headings, $rows];
    }

    protected function healthRows(BomHeader $header): array
    {
        $headings = ['级别', '问题类型', '说明', '行号'];
        $rows = [];

        foreach ($this->health->check($header) as $issue) {
            $rows[] = [$issue['severity'] === 'error' ? '错误' : '警告', $issue['category'], $issue['message'], $issue['line_no'] ?? ''];
        }

        return [$headings, $rows];
    }

    /** 标签打印数据：电子料一行一个位号标签，其余料一行一个物料标签。 */
    public function labelRows(BomHeader $header, int $copies = 1): array
    {
        $labels = [];

        foreach ($header->lines()->with('material')->get() as $line) {
            $designators = $line->designators ?: [];
            $name = $line->material->name ?? ($line->attrs['name'] ?? $line->value ?? '');
            $code = $line->material->material_code ?? '';

            if ($designators === []) {
                $designators = [''];
            }

            foreach ($designators as $designator) {
                $labels[] = [
                    'code' => $code,
                    'name' => $name,
                    'spec' => $line->spec ?: ($line->material->spec ?? ''),
                    'designator' => $designator,
                    'qty' => (float) $line->qty_per,
                    'category' => $line->categoryLabel(),
                    'bom' => $header->bom_code,
                    'version' => $header->version,
                ];
            }
        }

        return $copies > 1 ? array_merge(...array_fill(0, $copies, $labels)) : $labels;
    }
}
