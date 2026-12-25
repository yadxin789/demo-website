<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Package extends Model
{
    protected $connection = 'ec';
    protected $table = 'packages';

    protected $fillable = [
        'code', 'order_id', 'express_company_id', 'weight', 'length', 'width', 'height',
        'status', 'tracking_no', 'remark',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(PlatformOrder::class, 'order_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PackageItem::class, 'package_id');
    }
}
