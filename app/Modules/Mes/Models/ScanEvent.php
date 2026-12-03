<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ScanEvent 扫码记录（MES，2026-12-03）。
 *
 * 现场用扫码枪（键盘模拟）或摄像头扫到的每个码值都落一条，
 * action 区分：resolve（工作台解析）、lookup（业务页带入）、bind（父子批次绑定）。
 */
class ScanEvent extends BaseModel
{
    protected $fillable = ['code', 'code_type', 'ref_type', 'ref_id', 'action', 'user_id', 'payload'];

    protected $casts = ['payload' => 'array', 'created_at' => 'datetime', 'updated_at' => 'datetime'];

    public function scopeRecent($query, int $limit = 20)
    {
        return $query->latest('id')->limit($limit);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
