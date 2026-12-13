<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Audit\AuditLog;
use App\Authorization\Permission;
use App\Http\Controllers\Controller;
use App\Models\CallQueue;
use App\Models\User;
use App\Telephony\AgentAvailability;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Queues and their agents (ADR-0042); needs routing.manage. */
final class CallQueuesController extends Controller
{
    public function store(Request $request, AuditLog $audit): RedirectResponse
    {
        $queue = CallQueue::query()->create($this->validated($request, null));
        $audit->record('routing.queue.created', target: $queue, context: $this->settings($queue));

        return back()->with('status', __('Queue created.'));
    }

    public function update(Request $request, CallQueue $queue, AuditLog $audit): RedirectResponse
    {
        $before = $this->settings($queue);
        $queue->fill($this->validated($request, $queue))->save();
        $audit->record('routing.queue.updated', target: $queue, context: ['before' => $before, 'after' => $this->settings($queue)]);

        return back()->with('status', __('Queue saved.'));
    }

    /** Numbers that rang this queue stop taking calls until reassigned (ON DELETE SET NULL). */
    public function destroy(CallQueue $queue, AuditLog $audit): RedirectResponse
    {
        $audit->record('routing.queue.deleted', target: $queue, context: $this->settings($queue));
        $queue->delete();

        return back()->with('status', __('Queue deleted.'));
    }

    public function members(Request $request, CallQueue $queue, AgentAvailability $availability, ConnectionInterface $connection, AuditLog $audit): RedirectResponse
    {
        /** @var array{user_ids?: list<string>} $input */
        $input = $request->validate([
            'user_ids' => ['present', 'array', 'max:500'],
            'user_ids.*' => ['required', 'uuid', 'distinct'],
        ]);
        $wanted = $input['user_ids'] ?? [];

        // Row-level security limits this to the bound tenant's people.
        $agents = User::query()->with('roleAssignments')->whereIn('id', $wanted)->get()->keyBy('id');
        foreach ($wanted as $index => $id) {
            $agent = $agents->get($id);
            if ($agent === null || ! $agent->hasPermission(Permission::CallsHandle)) {
                throw ValidationException::withMessages(["user_ids.{$index}" => __('Only people who handle calls can join a queue.')]);
            }
        }

        $current = $queue->members()->pluck('users.id')->all();
        $added = array_values(array_diff($wanted, $current));
        $removed = array_values(array_diff($current, $wanted));

        $leaving = User::query()->whereIn('id', $removed)->get();

        $connection->transaction(function () use ($agents, $added, $leaving, $queue, $availability): void {
            foreach ($added as $id) {
                $agent = $agents->get($id);
                assert($agent instanceof User);
                $availability->joinQueue($agent, $queue->id);
            }
            foreach ($leaving as $agent) {
                $availability->leaveQueue($agent, $queue->id);
            }
        });

        if ($added !== [] || $removed !== []) {
            sort($added);
            sort($removed);
            $audit->record('routing.queue.members_changed', target: $queue, context: ['added' => $added, 'removed' => $removed]);
        }

        return back()->with('status', __('Queue agents saved.'));
    }

    /** @return array{name: string, ring_timeout_seconds: int, max_wait_seconds: int} */
    private function validated(Request $request, ?CallQueue $queue): array
    {
        /** @var array{name: string, ring_timeout_seconds: int, max_wait_seconds: int} $input */
        $input = $request->validate([
            'name' => [
                'required', 'string', 'max:80',
                Rule::unique('call_queues', 'name')->ignore($queue?->id),
            ],
            'ring_timeout_seconds' => ['required', 'integer', 'between:5,120'],
            'max_wait_seconds' => ['required', 'integer', 'between:10,3600'],
        ]);
        $input['name'] = trim($input['name']);

        return $input;
    }

    /** @return array{name: string, ring_timeout_seconds: int, max_wait_seconds: int} */
    private function settings(CallQueue $queue): array
    {
        return [
            'name' => $queue->name,
            'ring_timeout_seconds' => $queue->ring_timeout_seconds,
            'max_wait_seconds' => $queue->max_wait_seconds,
        ];
    }
}
