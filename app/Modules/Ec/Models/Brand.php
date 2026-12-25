<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Brand extends Model
{
    protected $connection = 'ec';
    protected $table = 'brands';

    protected $fillable = ['code', 'name', 'remark', 'status'];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'brand_id');
    }
}
