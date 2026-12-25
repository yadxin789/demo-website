<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use App\Modules\Ec\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApprovalInstance extends Model
{
    use BelongsToTenant;

    protected $connection = 'ec';
    protected $table = 'approval_instances';

    protected $fillable = [
        'tenant_id', 'code', 'business_type', 'business_id', 'title', 'initiator_id', 'status',
        'current_node', 'remark',
    ];

    public function nodes(): HasMany
    {
        return $this->hasMany(ApprovalNode::class, 'instance_id');
    }
}
