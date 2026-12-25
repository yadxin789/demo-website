<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryFlow extends Model
{
    protected $connection = 'ec';
    protected $table = 'inventory_flows';

    public $timestamps = false;

    protected $fillable = [
        'document_id', 'sku_id', 'warehouse_id', 'batch_id', 'location_id',
        'quantity', 'balance', 'remark', 'created_at',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(InventoryDocument::class, 'document_id');
    }

    public function sku(): BelongsTo
    {
        return $this->belongsTo(ProductSku::class, 'sku_id');
    }
}
