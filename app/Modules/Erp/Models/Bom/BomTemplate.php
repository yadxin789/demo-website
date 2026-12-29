<?php

namespace App\Modules\Erp\Models\Bom;

/**
 * 物料模板（DSL）：字段与校验规则存 JSON，表单按模板动态渲染。
 * 内置模板随种子写入，用户自定义模板优先级更高（is_builtin = false）。
 */
class BomTemplate extends \App\Modules\Erp\Models\BaseModel
{
    protected $fillable = ['name', 'category_key', 'version', 'schema', 'meta', 'is_builtin'];

    protected $casts = [
        'schema' => 'array',
        'meta' => 'array',
        'is_builtin' => 'boolean',
    ];

    public function fields(): array
    {
        return (array) ($this->schema['fields'] ?? []);
    }

    /**
     * 校验一组参数：必填、数值区间、上下限告警。
     *
     * @return array{errors: array<int,string>, warnings: array<int,string>}
     */
    public function validateParameters(array $parameters): array
    {
        $errors = [];
        $warnings = [];

        foreach ($this->fields() as $field) {
            $id = $field['fieldId'] ?? null;
            if (! $id) {
                continue;
            }

            $value = $parameters[$id] ?? null;

            if (($field['required'] ?? false) && ($value === null || $value === '')) {
                $errors[] = ($field['label'] ?? $id) . ' 必填';
                continue;
            }

            if ($value === null || $value === '' || ! is_numeric($value)) {
                continue;
            }

            $number = (float) $value;
            $label = $field['label'] ?? $id;
            $unit = $field['unit'] ?? '';

            if (isset($field['min']) && $number < (float) $field['min']) {
                $errors[] = "{$label} 不能小于 {$field['min']}{$unit}";
            }
            if (isset($field['max']) && $number > (float) $field['max']) {
                $errors[] = "{$label} 不能大于 {$field['max']}{$unit}";
            }
            if (isset($field['warnLow']) && $number < (float) $field['warnLow']) {
                $warnings[] = "{$label} 低于建议下限 {$field['warnLow']}{$unit}";
            }
            if (isset($field['warnHigh']) && $number > (float) $field['warnHigh']) {
                $warnings[] = "{$label} 高于建议上限 {$field['warnHigh']}{$unit}";
            }
        }

        return ['errors' => $errors, 'warnings' => $warnings];
    }
}
