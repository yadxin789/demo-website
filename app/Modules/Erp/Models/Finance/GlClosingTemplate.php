<?php

declare(strict_types=1);

namespace App\Modules\Erp\Models\Finance;

use App\Modules\Erp\Models\BaseModel;

/**
 * 期末结转模板：月结时按规则自动生成结转凭证的配置。
 */
class GlClosingTemplate extends BaseModel
{
    public const FREQUENCIES = [
        'monthly' => '每月',
        'quarterly' => '每季度末',
        'yearly' => '每年末',
    ];

    /** 存量期间码 → 该频率是否适用 */
    public const FREQUENCY_MONTHS = [
        'monthly' => [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12],
        'quarterly' => [3, 6, 9, 12],
        'yearly' => [12],
    ];

    protected $fillable = [
        'code', 'name', 'frequency', 'is_active', 'remark', 'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function lines()
    {
        return $this->hasMany(GlClosingTemplateLine::class, 'template_id')->orderBy('line_no');
    }

    public function frequencyLabel(): string
    {
        return self::FREQUENCIES[$this->frequency] ?? $this->frequency;
    }

    /** 期间码（2026-12）是否落在本模板的适用月份 */
    public function appliesTo(string $periodCode): bool
    {
        $month = (int) substr($periodCode, 5, 2);
        $months = self::FREQUENCY_MONTHS[$this->frequency] ?? self::FREQUENCY_MONTHS['monthly'];

        return in_array($month, $months, true);
    }
}