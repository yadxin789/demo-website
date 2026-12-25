<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShopCredential extends Model
{
    protected $connection = 'ec';
    protected $table = 'shop_credentials';

    protected $fillable = [
        'shop_id', 'credential_type', 'app_key_masked', 'token_masked', 'expires_at',
        'auth_status', 'last_verified_at', 'remark',
    ];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'shop_id');
    }
}
