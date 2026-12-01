<?php

namespace App\Modules\Shop\Models;

/**
 * 通用状态字典：按分组维护账号状态、单据状态等枚举。
 * group: user（账号）/ order（单据）等；code 为状态编码，name 为展示名。
 */
class Status extends BaseModel
{
    protected $fillable = ['group', 'code', 'name', 'description', 'sort_order', 'status'];
}
