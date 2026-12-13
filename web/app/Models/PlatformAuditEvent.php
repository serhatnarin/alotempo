<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use stdClass;

/**
 * One entry of the platform console's append-only audit log (ADR-0048).
 * Written only through App\Platform\PlatformAudit; the database numbers,
 * timestamps and chains it and refuses any change afterwards.
 *
 * @property string $id
 * @property int $sequence
 * @property string|null $staff_id
 * @property string $action
 * @property string|null $tenant_id
 * @property string|null $target_type
 * @property string|null $target_id
 * @property array<string, mixed> $context
 */
final class PlatformAuditEvent extends Model
{
    use HasUuids;

    public $timestamps = false;

    /** @var list<string> */
    protected $guarded = ['sequence', 'occurred_at', 'previous_hash', 'hash'];

    /** @var list<string> */
    protected $hidden = ['previous_hash', 'hash'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Platform audit events are append-only.'));
        self::deleting(fn () => throw new LogicException('Platform audit events are append-only.'));
    }

    /**
     * @return Attribute<array<string, mixed>, array<string, mixed>>
     */
    protected function context(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): array => $value === null ? [] : (array) json_decode($value, true, flags: JSON_THROW_ON_ERROR),
            set: fn (array $value): string => json_encode($value === [] ? new stdClass : $value, JSON_THROW_ON_ERROR),
        );
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'sequence' => 'integer',
        ];
    }
}
