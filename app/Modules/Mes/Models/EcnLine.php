<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * EcnLine 变更行（MES，P0-05）。
 *
 * target=bom：新增 / 修改 / 删除 BOM 组件行（物料 + 单件用量 + 损耗率 + 行序）。
 * target=routing：新增 / 修改 / 删除工序（工序号 + 名称 + 工作中心 + 标准工时 + 是否检验）。
 * 生效时由 EcnService 把这些行叠加到克隆出的新版本上。
 */
class EcnLine extends BaseModel
{
    public const CHANGE_TYPES = [
        'add' => '新增',
        'update' => '修改',
        'remove' => '删除',
    ];

    protected $fillable = [
        'ecn_id', 'target', 'change_type', 'material_id', 'qty_per', 'loss_rate', 'seq',
        'op_no', 'op_name', 'work_center_id', 'std_minutes', 'inspection_required', 'note',
    ];

    protected $casts = [
        'qty_per' => 'decimal:4',
        'loss_rate' => 'decimal:4',
        'std_minutes' => 'decimal:2',
        'inspection_required' => 'bool',
    ];

    public function ecn(): BelongsTo
    {
        return $this->belongsTo(Ecn::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class);
    }

    public function changeLabel(): string
    {
        return self::CHANGE_TYPES[$this->change_type] ?? $this->change_type;
    }
}
