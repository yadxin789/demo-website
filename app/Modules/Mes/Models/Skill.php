<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Skill 技能主数据（MES P1-02）。
 *
 * 技能用编码做业务键（如 SMT-PLACE），工序资质要求、人员持证都引用编码，
 * 改名不影响历史数据。默认有效期用于授证时自动算到期日。
 */
class Skill extends BaseModel
{
    public const CATEGORIES = [
        'operation' => '工序操作',
        'quality' => '质量检测',
        'equipment' => '设备维护',
        'safety' => '安全作业',
        'general' => '通用作业',
    ];

    public const LEVELS = [
        1 => '初级',
        2 => '中级',
        3 => '高级',
        4 => '技师',
    ];

    protected $fillable = ['code', 'name', 'category', 'validity_days', 'is_active', 'remark', 'source'];

    protected $casts = ['is_active' => 'bool', 'validity_days' => 'integer'];

    public function certifications(): HasMany
    {
        return $this->hasMany(UserSkill::class);
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }
}
