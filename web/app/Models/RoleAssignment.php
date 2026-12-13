<?php

declare(strict_types=1);

namespace App\Models;

use App\Authorization\Role;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One role held by one user in their tenant. Changed only through
 * App\Authorization\AssignRoles (audited).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $user_id
 * @property Role $role
 * @property string|null $assigned_by
 */
final class RoleAssignment extends Model
{
    use BelongsToTenant, HasUuids;

    public const null UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['user_id', 'role', 'assigned_by'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['role' => Role::class];
    }
}
