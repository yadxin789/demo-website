<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerGroup extends Model
{
    protected $connection = 'ec';
    protected $table = 'customer_groups';

    protected $fillable = ['code', 'name', 'rule', 'remark'];

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class, 'group_id');
    }
}
