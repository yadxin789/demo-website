<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use Illuminate\Support\Facades\DB;

/**
 * 演示级租户上下文：当前生效租户存于会话，默认归属主租户（id=1）。
 * 业务查询经 `scopeQuery` 统一追加 `tenant_id` 过滤；生产环境应替换为登录态绑定租户。
 */
class TenantContext
{
    public const DEFAULT_TENANT_ID = 1;

    public static function currentId(): int
    {
        $id = (int) session('ec_tenant_id', self::DEFAULT_TENANT_ID);
        return $id > 0 ? $id : self::DEFAULT_TENANT_ID;
    }

    public static function set(int $tenantId): void
    {
        session(['ec_tenant_id' => $tenantId]);
    }

    public static function isValid(int $tenantId): bool
    {
        return DB::connection('ec')->table('tenants')->where('id', $tenantId)->where('status', 'active')->exists();
    }

    /**
     * 给查询构造器追加当前租户范围。联表时必须传入主表名，避免 `tenant_id` 列名歧义。
     *
     * @param  \Illuminate\Database\QueryBuilder  $query
     * @return \Illuminate\Database\QueryBuilder
     */
    public static function scopeQuery($query, string $table)
    {
        return $query->where($table . '.tenant_id', self::currentId());
    }
}
