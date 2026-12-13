<?php

declare(strict_types=1);

namespace App\Http\Controllers\Telephony;

use App\Authorization\Permission;
use App\Http\Controllers\Controller;
use App\Models\AgentState;
use App\Models\CallNote;
use App\Models\CallQueue;
use App\Models\CallRecord;
use App\Models\User;
use App\Telephony\PhoneNumberMask;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Calls (ADR-0042): who is available or on a call right now (calls.monitor)
 * and recent calls. Supervisors and reporting roles see the whole call
 * centre; agents see only their own calls. Full phone numbers only for
 * calls.monitor; everyone else sees them masked (rulebook 04).
 */
final class CallsController extends Controller
{
    private const int PER_PAGE = 50;

    public function index(Request $request): Response
    {
        $viewer = $request->user();
        assert($viewer instanceof User);

        // Through the gates, which also refuse a user outside the bound tenant.
        $monitor = $viewer->can(Permission::CallsMonitor->value);
        $everyone = $monitor || $viewer->can(Permission::ReportsView->value);
        if (! $everyone && ! $viewer->can(Permission::CallsHandle->value)) {
            throw new AuthorizationException;
        }

        $queues = CallQueue::query()->pluck('name', 'id');
        $page = CallRecord::query()
            ->with('agent:id,name')
            ->when(! $everyone, fn ($query) => $query->where('user_id', $viewer->id))
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Note text (ADR-0044) for its author, supervisors and quality reviewers;
        // everyone else only learns that a note exists.
        $readsEveryNote = $monitor || $viewer->can(Permission::QualityReview->value);
        $notes = CallNote::query()
            ->whereIn('call_record_id', collect($page->items())->pluck('id'))
            ->get()
            ->keyBy('call_record_id');

        $records = $page->through(function (CallRecord $record) use ($monitor, $queues, $notes, $readsEveryNote, $viewer): array {
            $note = $notes->get($record->id);

            return [
                'id' => $record->id,
                'direction' => $record->direction,
                'from' => $monitor ? $record->from_e164 : PhoneNumberMask::mask($record->from_e164),
                'to' => $monitor ? $record->to_e164 : PhoneNumberMask::mask($record->to_e164),
                'queue' => $record->queue_id === null ? null : $queues->get($record->queue_id),
                'agent' => $record->agent?->name,
                'started_at' => $record->started_at->toIso8601ZuluString(),
                'answered' => $record->answered_at !== null,
                'talk_seconds' => $record->answered_at !== null && $record->ended_at !== null
                    ? (int) $record->answered_at->diffInSeconds($record->ended_at)
                    : null,
                'in_progress' => $record->ended_at === null,
                'has_note' => $note !== null,
                'note' => $note !== null && ($readsEveryNote || $note->user_id === $viewer->id) ? $note->body : null,
            ];
        });

        return Inertia::render('calls', [
            'agents' => $monitor ? $this->agents() : null,
            'calls' => $records,
            'scope' => $everyone ? 'tenant' : 'own',
        ]);
    }

    /** @return list<array{id: string, name: string, status: string, on_call: bool, since: string}> */
    private function agents(): array
    {
        $states = AgentState::query()
            ->join('users', 'users.id', '=', 'agent_states.user_id')
            ->orderBy('users.name')
            ->get(['agent_states.*', 'users.name as agent_name']);

        $agents = [];
        foreach ($states as $state) {
            $agents[] = [
                'id' => $state->user_id,
                'name' => (string) $state->getAttribute('agent_name'),
                'status' => $state->status->value,
                'on_call' => $state->active_call_id !== null,
                'since' => $state->status_changed_at->toIso8601ZuluString(),
            ];
        }

        return $agents;
    }
}
