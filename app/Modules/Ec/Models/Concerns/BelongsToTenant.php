<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models\Concerns;

use App\Modules\Ec\Services\TenantContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * 派生单据模型租户全局作用域：按当前租户自动过滤 tenant_id。
 * 仅适用于本表自带 tenant_id 列的派生主单表；共享主数据（供应商/仓库/币种等）不要引用。
 */
trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder) {
            $builder->where($builder->getModel()->getTable() . '.tenant_id', TenantContext::currentId());
        });
    }
}
