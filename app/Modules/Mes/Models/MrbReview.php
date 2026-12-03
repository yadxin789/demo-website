<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * MRB 评审记录（MES，P0-02）。
 *
 * 一次评审针对一张隔离单；chair 主持、member_ids 评审成员，
 * 结论（rework / concession / scrap / release）落定后由 QuarantineService 回写业务数据。
 */
class MrbReview extends BaseModel
{
    public const CONCLUSIONS = [
        'rework' => '返工',
        'concession' => '让步接收',
        'scrap' => '报废',
        'release' => '合格放行',
    ];

    protected $fillable = [
        'review_no', 'quarantine_id', 'chair_id', 'member_ids', 'meeting_at',
        'conclusion', 'note', 'status', 'decided_by', 'decided_at',
    ];

    protected $casts = [
        'member_ids' => 'array',
        'meeting_at' => 'datetime',
        'decided_at' => 'datetime',
    ];

    public function quarantine(): BelongsTo
    {
        return $this->belongsTo(Quarantine::class);
    }

    public function chair(): BelongsTo
    {
        return $this->belongsTo(User::class, 'chair_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** 成员姓名列表 */
    public function memberNames(): array
    {
        $ids = (array) ($this->member_ids ?? []);
        if ($ids === []) {
            return [];
        }

        return User::query()->whereIn('id', $ids)->orderBy('name')->pluck('name')->all();
    }
}
