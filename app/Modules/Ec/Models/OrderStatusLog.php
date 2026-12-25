<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderStatusLog extends Model
{
    protected $connection = 'ec';
    protected $table = 'order_status_logs';

    public $timestamps = false;

    protected $fillable = ['order_id', 'status', 'action_type', 'user_id', 'remark', 'created_at'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(PlatformOrder::class, 'order_id');
    }
}
