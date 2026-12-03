<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

/**
 * 对外写接口幂等记录。
 *
 * 同一 Idempotency-Key 重复提交时直接返回第一次的响应，避免 ERP 重试造成重复建单/重复加减库存。
 */
class IntegrationRequest extends BaseModel
{
    protected $table = 'integration_requests';

    protected $casts = [
        'response' => 'array',
        'status_code' => 'integer',
    ];
}
