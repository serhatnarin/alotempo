<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Telephony\AgentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An agent's availability (ADR-0042). The agent sets the status through
 * App\Telephony\AgentAvailability; call control reserves available agents
 * and owns active_call_id and last_call_ended_at.
 *
 * @property string $user_id
 * @property string $tenant_id
 * @property AgentStatus $status
 * @property CarbonImmutable $status_changed_at
 * @property string|null $active_call_id
 * @property CarbonImmutable|null $last_call_ended_at
 */
final class AgentState extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $fillable = ['user_id', 'status', 'status_changed_at'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => AgentStatus::class,
            'status_changed_at' => 'immutable_datetime',
            'last_call_ended_at' => 'immutable_datetime',
        ];
    }
}
