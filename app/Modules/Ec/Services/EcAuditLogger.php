<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use Illuminate\Support\Facades\DB;

/**
 * EC 操作审计写入辅助。
 *
 * 审计记录只追加、不更新、不删除；业务写动作统一经本服务落 `audit_logs`，
 * 避免各控制器散落写表逻辑。连接固定为 ec，不依赖默认连接。
 */
class EcAuditLogger
{
    /**
     * 写入一条审计记录。
     *
     * @param  string  $action  动作编码，如 shop.create / product.publish / order.ship
     * @param  string|null  $subject  业务对象标识（名称/编码/单号）
     * @param  array<string, mixed>  $detail  补充明细（JSON 落库）
     */
    public static function log(string $action, ?string $subject = null, array $detail = []): void
    {
        $user = auth('ec')->user();

        DB::connection('ec')->table('audit_logs')->insert([
            'user_id' => $user?->id,
            'action' => mb_substr($action, 0, 80),
            'subject' => $subject ? mb_substr($subject, 0, 160) : null,
            'detail' => $detail === [] ? null : json_encode($detail, JSON_UNESCAPED_UNICODE),
            'ip_address' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
