<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasRoles;
    use Notifiable;

    protected $connection = 'ec';
    protected $table = 'users';
    protected $guard_name = 'ec';

    protected $fillable = [
        'name', 'username', 'email', 'avatar_path', 'department_id', 'position_id',
        'password', 'status', 'last_login_at',
    ];

    protected $guarded = ['id'];
    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'position_id');
    }

    public function roleCode(): ?string
    {
        return DB::connection('ec')
            ->table('model_has_roles as mr')
            ->join('spatie_roles as r', 'r.id', '=', 'mr.role_id')
            ->where('mr.model_id', $this->id)
            ->where('mr.model_type', $this->getMorphClass())
            ->where('r.guard_name', 'ec')
            ->value('r.name');
    }

    public function primaryRoleName(): string
    {
        return $this->roleCode() ?? '';
    }

    public function roleLabel(): string
    {
        $role = $this->roleCode();
        return \App\Modules\Ec\Database\Seeders\RoleSeeder::ROLES[$role] ?? ($role ?: '未分配角色');
    }

    public function hasEcPermission(string $code): bool
    {
        return DB::connection('ec')
            ->table('model_has_roles as mr')
            ->join('spatie_roles as r', 'r.id', '=', 'mr.role_id')
            ->join('role_has_permissions as rp', 'rp.role_id', '=', 'mr.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('mr.model_id', $this->id)
            ->where('mr.model_type', $this->getMorphClass())
            ->where('r.guard_name', 'ec')
            ->where('p.guard_name', 'ec')
            ->where('p.name', $code)
            ->exists();
    }

    public function initials(): string
    {
        $name = trim((string) $this->name);
        return $name === '' ? '?' : mb_substr($name, 0, 1);
    }
}
