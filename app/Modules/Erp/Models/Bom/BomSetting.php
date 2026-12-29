<?php

namespace App\Modules\Erp\Models\Bom;

/** BOM 模块设置：落库覆盖默认值，读取时以库为准。 */
class BomSetting extends \App\Modules\Erp\Models\BaseModel
{
    protected $table = 'bom_settings';

    protected $fillable = ['key', 'value'];

    public const DEFAULTS = [
        'documents.max_mb' => '20',
        'documents.retention_days' => '30',
        'search.driver' => 'like',
        'labels.default_template' => '70x50',
        'labels.copies' => '1',
        'labels.auto_print' => '0',
        'features.alternates' => '1',
        'features.ecn' => '1',
        'features.specs' => '1',
        'features.quotes' => '1',
        'features.material_library' => '1',
        'features.excel_export' => '1',
    ];

    public static function get(string $key, ?string $default = null): ?string
    {
        $value = static::query()->where('key', $key)->value('value');

        return $value ?? $default ?? (self::DEFAULTS[$key] ?? null);
    }

    public static function put(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public static function enabled(string $feature): bool
    {
        return static::get('features.' . $feature, '1') === '1';
    }
}
