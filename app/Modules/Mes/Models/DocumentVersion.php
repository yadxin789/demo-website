<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * SOP 受控版本（MES P2-04）。
 *
 * 一个 SOP 可有多条版本记录，同一时刻最多一条 effective；改版必须新建版本，
 * 不允许原地改生效版本的内容与附件。
 */
class DocumentVersion extends BaseModel
{
    public const STATUS = [
        'draft' => '草稿',
        'pending' => '待审批',
        'effective' => '生效',
        'rejected' => '已驳回',
        'obsolete' => '已作废',
    ];

    protected $table = 'document_versions';

    protected $fillable = [
        'sop_document_id', 'seq', 'version_no', 'title', 'content',
        'file_path', 'file_name', 'file_hash', 'content_hash',
        'status', 'change_note', 'created_by', 'effective_on',
        'submitted_at', 'decided_at', 'decided_by', 'decision_note',
    ];

    protected $casts = [
        'effective_on' => 'date',
        'submitted_at' => 'datetime',
        'decided_at' => 'datetime',
    ];

    public function sop(): BelongsTo
    {
        return $this->belongsTo(SopDocument::class, 'sop_document_id');
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(DocumentSignature::class, 'document_version_id')->orderBy('signed_at');
    }

    public function statusLabel(): string
    {
        if ($this->status === 'effective'
            && $this->effective_on !== null
            && $this->effective_on->isFuture()) {
            return '已批准待生效';
        }

        return self::STATUS[$this->status] ?? $this->status;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['draft', 'pending', 'rejected'], true);
    }
}
