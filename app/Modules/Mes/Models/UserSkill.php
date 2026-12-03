<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * UserSkill 人员持证记录（MES P1-02）。
 *
 * 一人一技能一条；expires_at 为空表示长期有效。
 * 过期证书仍保留记录（便于补证追溯），但持证校验会判为不合格。
 */
class UserSkill extends BaseModel
{
    use SoftDeletes;

    public const WARN_DAYS = 30;

    protected $fillable = ['user_id', 'skill_id', 'level', 'certified_at', 'expires_at', 'certificate_no', 'source'];

    protected $casts = [
        'level' => 'integer',
        'certified_at' => 'date',
        'expires_at' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class);
    }

    public function levelLabel(): string
    {
        return Skill::LEVELS[$this->level] ?? ('L' . $this->level);
    }

    /** 剩余天数：正数=还有几天到期，0=今天到期，负数=已过期；null=长期有效。 */
    public function daysLeft(): ?int
    {
        if (! $this->expires_at) {
            return null;
        }

        return (int) round(today()->diffInDays($this->expires_at, false));
    }

    public function state(): string
    {
        $days = $this->daysLeft();
        if ($days === null) {
            return 'valid';
        }

        return $days < 0 ? 'expired' : ($days <= self::WARN_DAYS ? 'soon' : 'valid');
    }

    public function stateLabel(): string
    {
        $days = $this->daysLeft();
        if ($days === null) {
            return '长期有效';
        }

        if ($days < 0) {
            return '已过期 ' . abs($days) . ' 天';
        }

        return $days === 0 ? '今天到期' : '剩 ' . $days . ' 天';
    }
}
