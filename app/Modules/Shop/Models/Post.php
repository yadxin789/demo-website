<?php

namespace App\Modules\Shop\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 岗位字典：岗位是组织编制（岗位编码、名称、职责说明、排序），
 * 与角色（权限集合）区分；一个岗位对应一个标准角色（role_id），选定岗位后角色随之确定。
 */
class Post extends BaseModel
{
    protected $fillable = ['code', 'name', 'description', 'sort_order', 'status', 'role_id'];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
