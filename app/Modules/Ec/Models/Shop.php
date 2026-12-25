<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use App\Modules\Ec\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shop extends Model
{
    use BelongsToTenant;

    protected $connection = 'ec';
    protected $table = 'shops';

    protected $fillable = [
        'tenant_id', 'code', 'platform_id', 'name', 'nickname', 'shop_type', 'contact',
        'phone', 'address', 'status', 'auth_status', 'owner', 'last_synced_at', 'settings',
    ];

    public function platform(): BelongsTo
    {
        return $this->belongsTo(Platform::class, 'platform_id');
    }

    public function getPlatformNameAttribute(): ?string
    {
        return $this->platform?->name;
    }

    public function credentials(): HasMany
    {
        return $this->hasMany(ShopCredential::class, 'shop_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(PlatformOrder::class, 'shop_id');
    }
}
