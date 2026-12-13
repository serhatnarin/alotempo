<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A queue that inbound calls wait in until a member agent is free
 * (ADR-0042). Members are kept by App\Telephony\QueueMembership.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property int $ring_timeout_seconds
 * @property int $max_wait_seconds
 */
final class CallQueue extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = ['name', 'ring_timeout_seconds', 'max_wait_seconds'];

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'call_queue_members', 'queue_id', 'user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ring_timeout_seconds' => 'integer', 'max_wait_seconds' => 'integer'];
    }
}
