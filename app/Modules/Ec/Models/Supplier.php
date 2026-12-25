<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    protected $connection = 'ec';
    protected $table = 'suppliers';

    protected $fillable = ['code', 'name', 'contact', 'phone', 'settlement_method', 'status', 'remark'];

    public function purchaseRequests(): HasMany
    {
        return $this->hasMany(PurchaseRequest::class, 'supplier_id');
    }
}
