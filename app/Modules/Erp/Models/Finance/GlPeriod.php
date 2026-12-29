<?php

declare(strict_types=1);

namespace App\Modules\Erp\Models\Finance;

use App\Modules\Erp\Models\BaseModel;

class GlPeriod extends BaseModel
{
    protected $fillable = ['period_code', 'start_date', 'end_date', 'status', 'closed_by', 'closed_at'];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'closed_at' => 'datetime',
    ];

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }
}
