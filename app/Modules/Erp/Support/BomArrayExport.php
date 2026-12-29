<?php

namespace App\Modules\Erp\Support;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/** 通用数组导出：BOM 导出中心的所有模板都复用它，避免每种表格写一个 Export 类。 */
class BomArrayExport implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    public function __construct(
        protected array $headings,
        protected array $rows,
        protected string $title = 'BOM',
    ) {
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function title(): string
    {
        return mb_substr($this->title, 0, 28) ?: 'BOM';
    }
}
