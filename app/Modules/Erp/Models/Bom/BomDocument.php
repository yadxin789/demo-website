<?php

namespace App\Modules\Erp\Models\Bom;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** BOM 文档：规格书 / 图纸 / 认证 / 测试报告，挂在工程或条目上，按密级控制可见。 */
class BomDocument extends \App\Modules\Erp\Models\BaseModel
{
    public const CATEGORIES = [
        'spec' => '规格书',
        'drawing' => '图纸',
        'cert' => '认证',
        'test' => '测试报告',
        'other' => '其他',
    ];

    public const CONFIDENTIALITY = [
        'normal' => '普通',
        'confidential' => '机密',
        'secret' => '绝密',
    ];

    protected $fillable = [
        'bom_header_id', 'bom_line_id', 'material_id', 'category', 'title', 'doc_version',
        'file_path', 'original_name', 'mime', 'size', 'confidentiality', 'uploaded_by', 'is_void',
    ];

    protected $casts = [
        'size' => 'integer',
        'is_void' => 'boolean',
    ];

    public function header(): BelongsTo
    {
        return $this->belongsTo(BomHeader::class, 'bom_header_id');
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(BomLine::class, 'bom_line_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Erp\Models\Organization\User::class, 'uploaded_by');
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? (string) $this->category;
    }

    public function confidentialityLabel(): string
    {
        return self::CONFIDENTIALITY[$this->confidentiality] ?? (string) $this->confidentiality;
    }

    public function sizeLabel(): string
    {
        $size = (int) $this->size;

        return $size >= 1048576 ? round($size / 1048576, 1) . ' MB' : round($size / 1024, 1) . ' KB';
    }
}
