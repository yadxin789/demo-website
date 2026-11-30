<?php

namespace App\Modules\Erp\Models\Organization;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Modules\Erp\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Collection;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasPermissions;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    protected $connection = 'erp';

    /** HC-11：本产品独立 guard，spatie 靠它判断角色/权限归属 */
    protected $guard_name = 'erp';
    protected $table = 'users';

    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, HasRoles, HasPermissions, LogsActivity, Notifiable, BelongsToTenant {
        HasRoles::hasRole as spatieHasRole;
        HasPermissions::hasPermissionTo as spatieHasPermissionTo;
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'username',
        'name',
        'email',
        'password',
        'department_id',
        'position_id',
        'tenant_id',
        'avatar',
        'bio',
        'wecom_userid',
        'wecom_bound_at',
        'status',
        'last_login_at',
        'last_login_ip',
        'mfa_secret',
        'mfa_recovery_codes',
        'mfa_enabled_at',
        'mfa_last_verified_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'mfa_secret',
        'mfa_recovery_codes',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'department_id' => 'integer',
        'position_id' => 'integer',
        'status' => 'integer',
        'wecom_bound_at' => 'datetime',
        'last_login_at' => 'datetime',
        'mfa_secret' => 'encrypted',
        'mfa_recovery_codes' => 'array',
        'mfa_enabled_at' => 'datetime',
        'mfa_last_verified_at' => 'datetime',
    ];

    /**
     * 操作日志记录配置：记录除隐藏字段外的所有变更
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['username', 'name', 'email', 'department_id', 'position_id', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * 头像访问器：默认头像在 public/avatars/defaults，自定义头像在 public/storage/avatars。
     */
    public function getAvatarUrlAttribute(): ?string
    {
        if (! $this->avatar) {
            return null;
        }

        if (str_starts_with($this->avatar, 'defaults/')) {
            return asset('avatars/' . $this->avatar);
        }

        return asset('storage/avatars/' . $this->avatar);
    }

    public function position()
    {
        return $this->belongsTo(Position::class);
    }

    /**
     * 操作人统一展示口径：姓名 +（登录账号）。
     * 姓名与账号相同（实名账号）时只显示一次，避免"张三（张三）"。
     */
    public function getIdentityLabelAttribute(): string
    {
        $name = trim((string) $this->name);
        $username = trim((string) $this->username);

        if ($name === '') {
            $name = $username;
        }

        if ($username === '' || $name === $username) {
            return $name !== '' ? $name : '-';
        }

        return $name . '（' . $username . '）';
    }

    /** 岗位名称；岗位不是人名，只在需要时作为附属信息展示。 */
    public function getPositionLabelAttribute(): string
    {
        return (string) ($this->position?->pos_name ?? '');
    }

    /**
     * 岗位固有的角色名（岗位 → 角色映射，存于 positions.role_names）。
     *
     * 业务规则：演示账号按岗位虚拟，岗位一旦确定，其角色即确定；
     * 角色关联因历史数据 / 初始化遗漏缺失时，按岗位回落认定，不要求管理员手动补绑。
     * 只有外部新注册、尚未分配岗位的账号，才需要管理员在岗位管理中手动绑岗。
     *
     * @return array<int, string>
     */
    public function positionRoleNames(): array
    {
        $names = $this->position?->role_names;

        return is_array($names) ? array_values(array_filter($names, 'is_string')) : [];
    }

    /**
     * 生效角色名：已在 spatie 绑定的角色 ∪ 岗位固有角色，去重。
     * 侧栏菜单、工作台指标、角色判定统一以此为准。
     */
    public function effectiveRoleNames(): \Illuminate\Support\Collection
    {
        return collect($this->getRoleNames()->all())
            ->merge($this->positionRoleNames())
            ->unique()
            ->values();
    }

    /**
     * 岗位角色关联模型（带权限），供权限判定回落使用。
     */
    protected function positionRoles(): Collection
    {
        $names = $this->positionRoleNames();

        if ($names === []) {
            return new Collection();
        }

        return Role::on($this->getConnectionName())->whereIn('name', $names)->get();
    }

    /**
     * 角色判定回落：spatie 已绑角色未命中时，再按岗位固有角色认定。
     *
     * @param  string|int|array|Role|\Spatie\Permission\Contracts\Role  $roles
     */
    public function hasRole($roles, ?string $guard = null): bool
    {
        if ($this->spatieHasRole($roles, $guard)) {
            return true;
        }

        $needles = is_array($roles) ? $roles : [$roles];
        $positionRoles = $this->positionRoleNames();

        foreach ($needles as $needle) {
            if (is_string($needle) && in_array($needle, $positionRoles, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 权限判定回落：spatie 直连 / 角色链路未命中时，
     * 若该权限属于任一岗位角色目录，则视为有权限。
     */
    public function hasPermissionTo($permission, ?string $guardName = null): bool
    {
        try {
            if ($this->spatieHasPermissionTo($permission, $guardName)) {
                return true;
            }
        } catch (PermissionDoesNotExist $e) {
            // 角色链路未解析到时，继续按岗位角色目录判断
        }

        $permissionName = $permission instanceof Permission
            ? $permission->name
            : (is_string($permission) ? $permission : null);

        if ($permissionName === null) {
            return false;
        }

        return $this->positionRoles()
            ->flatMap(fn (Role $role) => $role->permissions)
            ->contains('name', $permissionName);
    }
}
