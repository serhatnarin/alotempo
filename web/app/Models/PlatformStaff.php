<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A SellTickets staff member allowed into the platform console (ADR-0048),
 * identified by the opaque IAM Identity Center user id. Holds no password:
 * Identity Center authenticates (with MFA) and this row only allows.
 *
 * @property string $id
 * @property string $identity_center_user_id
 * @property string|null $display_name
 * @property Carbon|null $last_signed_in_at
 * @property Carbon|null $disabled_at
 */
final class PlatformStaff extends Model implements AuthenticatableContract
{
    use Authenticatable, HasUuids;

    protected $table = 'platform_staff';

    /** @var list<string> */
    protected $fillable = ['identity_center_user_id', 'display_name'];

    protected static function booted(): void
    {
        self::deleting(fn () => throw new LogicException('Platform staff are disabled, never deleted (their audit trail refers to them).'));
    }

    public function isActive(): bool
    {
        return $this->disabled_at === null;
    }

    /**
     * Staff have no password: they sign in only through Identity Center.
     * The session guard treats an empty hash as "no password", and no
     * password check can ever match it.
     */
    public function getAuthPassword(): string
    {
        return '';
    }

    public function getRememberTokenName(): string
    {
        return '';
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'last_signed_in_at' => 'immutable_datetime',
            'disabled_at' => 'immutable_datetime',
        ];
    }
}
