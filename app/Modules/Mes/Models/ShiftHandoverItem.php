<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 交接班事项（MES P1-06）：生产 / 质量 / 设备 / 安全 / 物料 / 其他。
 */
class ShiftHandoverItem extends BaseModel
{
    public const CATEGORIES = [
        'production' => '生产进度',
        'quality' => '质量异常',
        'equipment' => '设备状态',
        'safety' => '安全事项',
        'material' => '物料短缺',
        'other' => '其他',
    ];

    public const SEVERITIES = [
        'normal' => '一般',
        'watch' => '关注',
        'critical' => '严重',
    ];

    protected $fillable = ['handover_id', 'category', 'title', 'detail', 'severity', 'status', 'owner', 'sort'];

    protected function casts(): array
    {
        return ['handover_id' => 'integer', 'sort' => 'integer'];
    }

    public function handover(): BelongsTo
    {
        return $this->belongsTo(ShiftHandover::class, 'handover_id');
    }
}
