<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A call detail record, written by call control (ADR-0042) and read-only
 * for the web application. Retention: 2 years (rulebook 04).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $direction
 * @property string|null $from_e164
 * @property string|null $to_e164
 * @property string|null $user_id
 * @property string|null $queue_id
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $answered_at
 * @property CarbonImmutable|null $ended_at
 * @property string|null $hangup_cause
 */
final class CallRecord extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var list<string> */
    protected $hidden = ['carrier_route_set'];

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'answered_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ];
    }
}
