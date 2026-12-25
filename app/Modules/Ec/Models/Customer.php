<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use App\Modules\Ec\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use BelongsToTenant;

    protected $connection = 'ec';
    protected $table = 'customers';

    protected $fillable = [
        'tenant_id', 'platform_customer_no', 'nickname', 'group_id', 'total_orders',
        'total_amount', 'last_order_at',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'group_id');
    }

    public function getGroupNameAttribute(): ?string
    {
        return $this->group?->name;
    }
}
