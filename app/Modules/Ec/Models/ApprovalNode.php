<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApprovalNode extends Model
{
    protected $connection = 'ec';
    protected $table = 'approval_nodes';

    protected $fillable = [
        'instance_id', 'node_name', 'approver_id', 'status', 'comment', 'acted_at',
    ];

    public function instance(): BelongsTo
    {
        return $this->belongsTo(ApprovalInstance::class, 'instance_id');
    }
}
