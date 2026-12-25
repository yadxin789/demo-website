<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformSkuMapping extends Model
{
    protected $connection = 'ec';
    protected $table = 'platform_sku_mappings';

    protected $fillable = [
        'sku_id', 'shop_id', 'platform_sku', 'platform_product_no', 'platform_url',
        'publish_status', 'sync_status', 'published_at', 'fail_reason',
    ];

    public function sku(): BelongsTo
    {
        return $this->belongsTo(ProductSku::class, 'sku_id');
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'shop_id');
    }
}
