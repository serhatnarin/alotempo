<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A subscribing contact centre (data controller). Row-level security keys
 * this table on its own id, so a request sees only the tenant it is bound to.
 *
 * @property string $id
 * @property string $slug
 * @property string $name
 * @property string $default_locale
 * @property string $status
 */
#[Fillable(['slug', 'name', 'default_locale', 'status'])]
final class Tenant extends Model
{
    use HasUuids;

    /** @return HasMany<TenantDomain, $this> */
    public function domains(): HasMany
    {
        return $this->hasMany(TenantDomain::class);
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
