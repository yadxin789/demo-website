<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/**
 * 智能制造 MES 的登录用户。
 *
 * 硬约束（HC-11）：五个产品各有自己的 users 表、User 模型、guard。
 * 五个模型类名相同但命名空间不同，互不引用，不做单点登录。
 */
class User extends Authenticatable
{
    use HasRoles;
    use Notifiable;

    protected $connection = 'mes';
    protected $table = 'users';

    /** spatie 角色/权限按 guard 隔离，MES 用自己的 guard（HC-11） */
    protected $guard_name = 'mes';

    protected $fillable = ['name', 'username', 'email', 'employee_no', 'team', 'department_id', 'position_id', 'primary_role', 'factory_id', 'workshop_id', 'line_id', 'warehouse_id', 'station', 'password', 'status', 'last_login_at'];

    protected $guarded = ['id'];
    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** 组织关系（S12-M05）：账号挂部门与岗位 */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'position_id');
    }

    public function factory(): BelongsTo
    {
        return $this->belongsTo(Factory::class, 'factory_id');
    }

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class, 'workshop_id');
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(ProductionLine::class, 'line_id');
    }

    /** 主角色：优先 primary_role，其次 roles 第一个 */
    public function primaryRoleName(): string
    {
        $role = $this->primary_role ?: $this->roles->first()?->name;

        return (string) ($role ?? '');
    }

    /** 当前角色中文名（侧边栏 / 顶栏下拉展示） */
    public function roleLabel(): string
    {
        $role = $this->primaryRoleName();
        return \App\Modules\Mes\Database\Seeders\RoleSeeder::ROLES[$role] ?? ($role ?: '未分配角色');
    }

    /** 头像占位首字符 */
    public function initials(): string
    {
        $name = trim((string) $this->name);

        return $name === '' ? '?' : mb_substr($name, 0, 1);
    }
}