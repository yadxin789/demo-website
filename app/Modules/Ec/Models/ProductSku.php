<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductSku extends Model
{
    protected $connection = 'ec';
    protected $table = 'product_skus';

    protected $fillable = [
        'product_id', 'sku_code', 'barcode', 'specs', 'cost_price', 'sale_price',
        'weight', 'status', 'stock_qty',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class, 'sku_id');
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(PlatformSkuMapping::class, 'sku_id');
    }
}
