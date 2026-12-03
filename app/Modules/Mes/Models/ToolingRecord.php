<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ToolingRecord 工装量具履历（P1-01）：校准 / 保养 / 使用 / 维修。
 */
class ToolingRecord extends BaseModel
{
    protected $fillable = [
        'tooling_id', 'type', 'performed_at', 'performed_by', 'result', 'qty', 'next_due_at', 'note', 'source',
    ];

    protected $casts = [
        'performed_at' => 'date',
        'next_due_at' => 'date',
        'qty' => 'integer',
    ];

    public function tooling(): BelongsTo
    {
        return $this->belongsTo(Tooling::class);
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function typeLabel(): string
    {
        return Tooling::RECORD_TYPES[$this->type] ?? $this->type;
    }

    public function resultLabel(): string
    {
        return Tooling::RESULTS[$this->result] ?? $this->result;
    }
}
