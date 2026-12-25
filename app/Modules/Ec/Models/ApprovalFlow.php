<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;

class ApprovalFlow extends Model
{
    protected $connection = 'ec';
    protected $table = 'approval_flows';

    protected $fillable = ['code', 'name', 'business_type', 'nodes', 'status', 'remark'];
}
