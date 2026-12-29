<?php

namespace App\Modules\Erp\Models\Bom;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ECN 变更单：只可追加不可删除；approved 后生效即升版并生成只读快照。
 */
class BomEcnRecord extends \App\Modules\Erp\Models\BaseModel
{
    public const DRAFT = 'draft';

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const EFFECTIVE = 'effective';

    // 兼容别名（控制器/视图/种子统一使用 STATUS_ 前缀）
    public const STATUS_DRAFT = self::DRAFT;

    public const STATUS_PENDING = self::PENDING;

    public const STATUS_APPROVED = self::APPROVED;

    public const STATUS_REJECTED = self::REJECTED;

    public const STATUS_EFFECTIVE = self::EFFECTIVE;

    public const STATUSES = [
        self::DRAFT => '草稿',
        self::PENDING => '待审批',
        self::APPROVED => '已批准',
        self::REJECTED => '已驳回',
        self::EFFECTIVE => '已生效',
    ];

    public const TYPE_ADD = 'add';

    public const TYPE_REMOVE = 'remove';

    public const TYPE_MODIFY = 'modify';

    public const TYPE_REPLACE = 'replace';

    public const TYPES = [
        self::TYPE_ADD => '新增',
        self::TYPE_REMOVE => '删除',
        self::TYPE_MODIFY => '修改',
        self::TYPE_REPLACE => '换料',
    ];

    public const MODE_IMMEDIATE = 'immediate';

    public const MODE_DATE = 'date';

    public const MODE_BATCH = 'batch';

    public const MODES = [
        self::MODE_IMMEDIATE => '立即生效',
        self::MODE_DATE => '指定日期',
        self::MODE_BATCH => '按批次',
    ];

    protected $fillable = [
        'bom_header_id', 'code', 'change_type', 'content', 'reason', 'status',
        'effective_mode', 'effective_date', 'batch_no', 'impact', 'disposal',
        'approver_id', 'approval_note', 'affected_version', 'snapshot_id', 'actor_id',
    ];

    protected $casts = [
        'effective_date' => 'date',
    ];

    public function header(): BelongsTo
    {
        return $this->belongsTo(BomHeader::class, 'bom_header_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Erp\Models\Organization\User::class, 'approver_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Erp\Models\Organization\User::class, 'actor_id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? (string) $this->status;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->change_type] ?? (string) $this->change_type;
    }

    public function modeLabel(): string
    {
        return self::MODES[$this->effective_mode] ?? (string) $this->effective_mode;
    }

    public function statusBadge(): string
    {
        return match ($this->status) {
            self::DRAFT => 'secondary',
            self::PENDING => 'warning text-dark',
            self::APPROVED => 'info text-dark',
            self::EFFECTIVE => 'success',
            self::REJECTED => 'danger',
            default => 'light',
        };
    }
}
