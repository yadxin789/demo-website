<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ecn 工程变更通知（MES，P0-05）。
 *
 * 一张 ECN 对应一个产品的一次工程变更：可能只改 BOM、只改工艺路线，或两者同时改。
 * 审批通过后「生效」会把当前版本克隆成新版本并叠加变更行，旧版本归档，
 * 已下达的历史工单仍指向旧版本，保证追溯链不断。
 */
class Ecn extends BaseModel
{
    public const STATUSES = [
        'draft' => '草稿',
        'reviewing' => '评审中',
        'approved' => '已审批',
        'applied' => '已生效',
        'rejected' => '已驳回',
    ];

    public const TYPES = [
        'bom' => 'BOM 变更',
        'routing' => '工艺变更',
        'both' => 'BOM + 工艺',
    ];

    protected $fillable = [
        'ecn_no', 'title', 'type', 'product_material_id', 'bom_id', 'routing_id',
        'reason', 'change_desc', 'impact_note', 'status', 'effective_at',
        'applicant_id', 'approver_id', 'reject_reason',
        'submitted_at', 'approved_at', 'applied_at', 'source',
    ];

    protected $casts = [
        'effective_at' => 'date',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'applied_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'product_material_id');
    }

    public function bom(): BelongsTo
    {
        return $this->belongsTo(Bom::class);
    }

    public function routing(): BelongsTo
    {
        return $this->belongsTo(Routing::class);
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(EcnLine::class);
    }

    public function bomLines(): HasMany
    {
        return $this->hasMany(EcnLine::class)->where('target', 'bom');
    }

    public function routingLines(): HasMany
    {
        return $this->hasMany(EcnLine::class)->where('target', 'routing');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(EcnReview::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
