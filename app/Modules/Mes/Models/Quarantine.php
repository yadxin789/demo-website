<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 隔离单模型（MES，P0-02）。
 *
 * 只引用 MES 自己的表：defects / inspections / lots / work_orders / materials / users。
 */
class Quarantine extends BaseModel
{
    public const STATUSES = [
        'quarantined' => '隔离中',
        'reviewing' => '评审中',
        'rework' => '转返工',
        'concession' => '让步接收',
        'scrap' => '报废',
        'released' => '合格放行',
    ];

    /** 终态：不再接受评审或再次处置 */
    public const FINAL = ['rework', 'concession', 'scrap', 'released'];

    protected $fillable = [
        'quarantine_no', 'source_type', 'defect_id', 'inspection_id', 'lot_no',
        'work_order_id', 'material_id', 'qty', 'unit', 'defect_code', 'reason',
        'location', 'status', 'decision', 'decision_note', 'created_by',
        'quarantined_at', 'closed_at', 'remark',
    ];

    protected $casts = [
        'qty' => 'decimal:3',
        'quarantined_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function defect(): BelongsTo
    {
        return $this->belongsTo(Defect::class);
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(MrbReview::class);
    }

    public function isFinal(): bool
    {
        return in_array($this->status, self::FINAL, true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** 隔离天数（终态按结案时间算） */
    public function ageDays(): int
    {
        $from = $this->quarantined_at ?? $this->created_at;
        $to = $this->closed_at ?? now();

        return $from ? max(0, (int) $from->diffInDays($to)) : 0;
    }
}
