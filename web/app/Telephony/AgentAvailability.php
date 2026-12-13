<?php

declare(strict_types=1);

namespace App\Telephony;

use App\Authorization\Permission;
use App\Models\AgentState;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;

/**
 * Agent availability and queue membership (ADR-0042). Only users who may
 * handle calls can be available or sit in a queue; when that permission
 * goes, withdraw() takes them out of every queue and offline in the same
 * transaction as the role change.
 */
final readonly class AgentAvailability
{
    public function __construct(private ConnectionInterface $connection) {}

    public function set(User $agent, AgentStatus $status): AgentState
    {
        if ($status !== AgentStatus::Offline && ! $agent->hasPermission(Permission::CallsHandle)) {
            throw new AuthorizationException(__('You may not handle calls.'));
        }

        return $this->connection->transaction(function () use ($agent, $status): AgentState {
            $state = AgentState::query()->lockForUpdate()->find($agent->id)
                ?? new AgentState(['user_id' => $agent->id]);
            if ($state->exists && $state->status === $status) {
                return $state;
            }
            $state->fill(['status' => $status, 'status_changed_at' => CarbonImmutable::now()]);
            $state->save();

            return $state;
        });
    }

    public function joinQueue(User $agent, string $queueId): void
    {
        if (! $agent->hasPermission(Permission::CallsHandle)) {
            throw new AuthorizationException(__('You may not handle calls.'));
        }
        $this->connection->table('call_queue_members')->insertOrIgnore([
            'queue_id' => $queueId,
            'user_id' => $agent->id,
        ]);
    }

    public function leaveQueue(User $agent, string $queueId): void
    {
        $this->connection->table('call_queue_members')
            ->where('queue_id', $queueId)
            ->where('user_id', $agent->id)
            ->delete();
    }

    /** Called when the user can no longer handle calls. */
    public function withdraw(User $agent): void
    {
        $this->connection->transaction(function () use ($agent): void {
            $this->connection->table('call_queue_members')->where('user_id', $agent->id)->delete();
            $this->connection->table('agent_states')
                ->where('user_id', $agent->id)
                ->where('status', '<>', AgentStatus::Offline->value)
                ->update(['status' => AgentStatus::Offline->value, 'status_changed_at' => CarbonImmutable::now()]);
        });
    }
}
