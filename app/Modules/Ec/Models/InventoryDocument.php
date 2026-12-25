<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryDocument extends Model
{
    protected $connection = 'ec';
    protected $table = 'inventory_documents';

    protected $fillable = ['code', 'type', 'warehouse_id', 'status', 'remark', 'operator_id'];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function flows(): HasMany
    {
        return $this->hasMany(InventoryFlow::class, 'document_id');
    }
}
