<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * EquipmentRepair 模型（MES）。
 *
 * extends BaseModel：$connection = 'mes'，表名列名都不带产品前缀（MC-01）。
 * 本类不引用 ERP / PM / Shop 的任何类或表（MC-03）。
 */
class EquipmentRepair extends BaseModel
{
    /** 停机原因分类（P0-04 设备可靠性） */
    public const REASONS = [
        'MECH' => '机械故障',
        'ELEC' => '电气故障',
        'PNEU' => '气路 / 液压',
        'TOOL' => '刀具 / 模具',
        'MATERIAL' => '缺料待机',
        'CHANGE' => '换型调试',
        'PROGRAM' => '程序 / 参数',
        'OTHER' => '其他',
    ];

    protected $fillable = [
        'equipment_id', 'fault_desc', 'downtime_reason', 'reported_by', 'handler_id',
        'down_minutes', 'downtime_start', 'downtime_end', 'status', 'source', 'fixed_at',
    ];

    protected $casts = [
        'fixed_at' => 'datetime',
        'downtime_start' => 'datetime',
        'downtime_end' => 'datetime',
        'down_minutes' => 'integer',
    ];

    public function reasonLabel(): string
    {
        return self::REASONS[$this->downtime_reason] ?? '未分类';
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handler_id');
    }
}