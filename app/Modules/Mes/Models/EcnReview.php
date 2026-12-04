<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ECN 会签记录（Sprint 1 / P0）。
 */
class EcnReview extends BaseModel
{
    protected $fillable = [
        'ecn_id', 'reviewer_id', 'reviewer_role', 'decision', 'comment', 'reviewed_at',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
    ];

    public function ecn(): BelongsTo
    {
        return $this->belongsTo(Ecn::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
