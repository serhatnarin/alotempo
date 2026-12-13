<?php

declare(strict_types=1);

namespace App\Models;

use App\Authorization\Permission;
use App\Authorization\Role;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * A person who signs in to one tenant (agent, supervisor, admin and so on).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $email
 * @property string $locale
 */
#[Fillable(['name', 'email', 'password', 'locale'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
final class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use BelongsToTenant, HasFactory, HasUuids, Notifiable, TwoFactorAuthenticatable;

    /** @var list<Permission>|null */
    private ?array $permissionCache = null;

    /** @return HasMany<RoleAssignment, $this> */
    public function roleAssignments(): HasMany
    {
        return $this->hasMany(RoleAssignment::class);
    }

    /** @return list<Role> */
    public function roles(): array
    {
        return array_values($this->roleAssignments->map(fn (RoleAssignment $a): Role => $a->role)->all());
    }

    /** @return list<Permission> */
    public function permissions(): array
    {
        if ($this->permissionCache === null) {
            $permissions = [];
            foreach ($this->roles() as $role) {
                foreach ($role->permissions() as $permission) {
                    $permissions[$permission->value] = $permission;
                }
            }
            $this->permissionCache = array_values($permissions);
        }

        return $this->permissionCache;
    }

    public function hasPermission(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /** Roles changed: drop what was derived from the old set. */
    public function forgetPermissions(): void
    {
        $this->permissionCache = null;
        $this->unsetRelation('roleAssignments');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
