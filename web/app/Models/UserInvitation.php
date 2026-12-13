<?php

declare(strict_types=1);

namespace App\Models;

use App\Authorization\Role;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An invitation to join a tenant with given roles (ADR-0039).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $email
 * @property string $name
 * @property string $locale
 * @property list<Role> $roles
 * @property string $token_hash
 * @property string|null $invited_by
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $accepted_at
 * @property CarbonImmutable|null $revoked_at
 * @property string|null $accepted_user_id
 * @property CarbonImmutable $created_at
 */
final class UserInvitation extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = ['email', 'name', 'locale', 'roles', 'token_hash', 'invited_by', 'expires_at'];

    /** @var list<string> */
    protected $hidden = ['token_hash'];

    public function isOpen(): bool
    {
        return $this->accepted_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
    }

    /**
     * Invitations that are neither accepted nor revoked (expired ones included).
     *
     * @param  Builder<self>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('accepted_at')->whereNull('revoked_at');
    }

    /** @return Attribute<list<Role>, list<Role>> */
    protected function roles(): Attribute
    {
        return Attribute::make(
            get: fn (string $value): array => array_values(array_map(
                fn (string $role): Role => Role::from($role),
                (array) json_decode($value, true, flags: JSON_THROW_ON_ERROR),
            )),
            set: fn (array $roles): string => json_encode(array_values(array_map(fn (Role $role): string => $role->value, $roles)), JSON_THROW_ON_ERROR),
        );
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
