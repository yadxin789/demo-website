<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Platform extends Model
{
    protected $connection = 'ec';
    protected $table = 'platforms';

    protected $fillable = ['code', 'name', 'icon', 'status', 'capabilities', 'sort', 'remark'];

    public function shops(): HasMany
    {
        return $this->hasMany(Shop::class);
    }
}
