<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 文档电子签名（MES P2-04）。
 *
 * 只增不删：签名字段一旦写入不允许修改，页面与接口都不提供编辑/删除入口。
 * 每条签名都带「含义声明」与签名时点的内容指纹，用于文件被替换后的比对。
 */
class DocumentSignature extends BaseModel
{
    public const ACTIONS = [
        'submit' => '提交审批',
        'approve' => '批准生效',
        'reject' => '驳回',
        'obsolete' => '作废',
        'acknowledge' => '阅读确认',
    ];

    /** 必须填写含义声明的动作 */
    public const MEANING_REQUIRED = ['approve', 'reject', 'obsolete'];

    protected $table = 'document_signatures';

    /** 只有 signed_at，不需要 created_at/updated_at */
    public $timestamps = false;

    protected $fillable = [
        'document_version_id', 'sop_document_id', 'action', 'signer_name',
        'signer_role', 'meaning', 'content_hash', 'password_ok', 'ip', 'user_agent', 'signed_at',
    ];

    protected $casts = [
        'password_ok' => 'boolean',
        'signed_at' => 'datetime',
    ];

    public function version(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'document_version_id');
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }
}
