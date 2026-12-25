<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewTask extends Model
{
    protected $connection = 'ec';
    protected $table = 'review_tasks';

    protected $fillable = ['picking_task_id', 'status', 'reviewer_id', 'remark'];

    public function task(): BelongsTo
    {
        return $this->belongsTo(PickingTask::class, 'picking_task_id');
    }
}
