<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasRoles;
    use Notifiable;

    protected $connection = 'ec';
    protected $table = 'users';
    protected $guard_name = 'ec';

    protected $fillable = [
        'name', 'username', 'email', 'department_id', 'position_id',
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

    public function primaryRoleName(): string
    {
        return (string) ($this->roles->first()?->name ?? '');
    }

    public function roleLabel(): string
    {
        $role = $this->primaryRoleName();
        return \App\Modules\Ec\Database\Seeders\RoleSeeder::ROLES[$role] ?? ($role ?: '未分配角色');
    }

    public function initials(): string
    {
        $name = trim((string) $this->name);
        return $name === '' ? '?' : mb_substr($name, 0, 1);
    }
}
