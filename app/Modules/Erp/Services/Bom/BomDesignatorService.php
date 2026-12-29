<?php

namespace App\Modules\Erp\Services\Bom;

use App\Modules\Erp\Models\Bom\BomLine;

/**
 * 位号处理：多值解析（逗号/空白）、区间展开（C1-C24、R1~R10）、格式校验、
 * 同工程同层级唯一性检查。位号冲突是 BOM 健康检查的固定问题项。
 */
class BomDesignatorService
{
    public const FORMAT = '/^[A-Za-z]+\d+$/';

    public const RANGE = '/^([A-Za-z]+)(\d+)\s*[-~]\s*([A-Za-z]*)(\d+)$/';

    /**
     * @param  array<int,mixed>|string|null  $designators
     * @return array<int,string>
     */
    public function normalize(array|string|null $designators): array
    {
        if ($designators === null || $designators === '') {
            return [];
        }

        $values = is_array($designators)
            ? $designators
            : (preg_split('/[,\s]+/', trim($designators)) ?: []);

        $normalized = [];

        foreach ($values as $value) {
            foreach ($this->expand((string) $value) as $designator) {
                if ($designator !== '' && ! in_array($designator, $normalized, true)) {
                    $normalized[] = $designator;
                }
            }
        }

        return $normalized;
    }

    /**
     * @return array<int,string>
     */
    protected function expand(string $value): array
    {
        $value = strtoupper(trim($value));

        if ($value === '') {
            return [];
        }

        if (preg_match(self::RANGE, $value, $matches) !== 1) {
            return [$value];
        }

        [$prefix, $start, $endPrefix, $end] = [$matches[1], (int) $matches[2], $matches[3] !== '' ? $matches[3] : $matches[1], (int) $matches[4]];

        if ($endPrefix !== $prefix || $end < $start || $end - $start > 999) {
            return [$value];
        }

        $pad = strlen($matches[2]);
        $expanded = [];

        for ($index = $start; $index <= $end; $index++) {
            $expanded[] = $prefix . str_pad((string) $index, $pad, '0', STR_PAD_LEFT);
        }

        return $expanded;
    }

    /**
     * @param  array<int,mixed>|string|null  $designators
     * @return array{valid: bool, normalized: array<int,string>, errors: array<int,string>}
     */
    public function validate(array|string|null $designators, ?int $bomHeaderId = null, ?int $parentId = null, ?int $excludeLineId = null): array
    {
        $normalized = $this->normalize($designators);
        $errors = [];

        foreach ($normalized as $designator) {
            if (preg_match(self::FORMAT, $designator) !== 1) {
                $errors[] = "位号 {$designator} 格式无效（应为字母+数字，如 R12）。";
            }
        }

        foreach ($this->duplicates($normalized, $bomHeaderId, $parentId, $excludeLineId) as $designator) {
            $errors[] = "位号 {$designator} 在同工程同层级已存在。";
        }

        return ['valid' => $errors === [], 'normalized' => $normalized, 'errors' => $errors];
    }

    /**
     * @param  array<int,string>  $normalized
     * @return array<int,string>
     */
    protected function duplicates(array $normalized, ?int $bomHeaderId, ?int $parentId, ?int $excludeLineId): array
    {
        if ($normalized === [] || $bomHeaderId === null) {
            return [];
        }

        $query = BomLine::query()->where('bom_header_id', $bomHeaderId);

        $parentId === null ? $query->whereNull('parent_id') : $query->where('parent_id', $parentId);

        if ($excludeLineId !== null) {
            $query->where('id', '!=', $excludeLineId);
        }

        $used = [];
        foreach ($query->get(['id', 'designators', 'ref_des']) as $line) {
            foreach ($this->normalize($line->designators ?: $line->ref_des) as $existing) {
                $used[$existing] = true;
            }
        }

        return array_values(array_filter($normalized, fn (string $d): bool => isset($used[$d])));
    }

    /** 全工程位号冲突清单：位号 => 行号列表（>1 即冲突）。 */
    public function conflicts(int $bomHeaderId): array
    {
        $map = [];

        foreach (BomLine::query()->where('bom_header_id', $bomHeaderId)->get(['id', 'line_no', 'designators', 'ref_des']) as $line) {
            foreach ($this->normalize($line->designators ?: $line->ref_des) as $designator) {
                $map[$designator][] = $line->line_no ?: $line->id;
            }
        }

        return array_filter($map, fn (array $rows): bool => count($rows) > 1);
    }
}
