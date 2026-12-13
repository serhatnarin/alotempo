<?php

declare(strict_types=1);

namespace App\Http\Controllers\Telephony;

use App\Audit\AuditLog;
use App\Http\Controllers\Controller;
use App\Models\CallNote;
use App\Models\CallRecord;
use App\Models\User;
use App\Telephony\PhoneNumberMask;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Wrap-up notes (ADR-0044): the agent who handled a call writes its note
 * until 24 hours after it ended. The body is never logged or audited.
 */
final class CallNotesController extends Controller
{
    /** The agent's most recent finished call, for the desk's wrap-up box. */
    public function last(Request $request): JsonResponse
    {
        $agent = $request->user();
        assert($agent instanceof User);

        $call = CallRecord::query()
            ->where('user_id', $agent->id)
            ->whereNotNull('ended_at')
            ->where('ended_at', '>=', CarbonImmutable::now()->subHours(CallNote::EDITABLE_HOURS))
            ->orderByDesc('ended_at')
            ->first();

        if ($call === null) {
            return new JsonResponse(['call' => null], headers: ['Cache-Control' => 'no-store']);
        }
        $note = CallNote::query()->where('call_record_id', $call->id)->first();

        return new JsonResponse(['call' => [
            'id' => $call->id,
            'direction' => $call->direction,
            'party' => PhoneNumberMask::mask($call->direction === 'inbound' ? $call->from_e164 : $call->to_e164),
            'ended_at' => $call->ended_at?->toIso8601ZuluString(),
            'note' => $note?->body,
        ]], headers: ['Cache-Control' => 'no-store']);
    }

    public function update(Request $request, CallRecord $call, AuditLog $audit): JsonResponse
    {
        $agent = $request->user();
        assert($agent instanceof User);

        $editableFrom = CarbonImmutable::now()->subHours(CallNote::EDITABLE_HOURS);
        if ($call->user_id !== $agent->id || $call->ended_at === null || $call->ended_at->lessThan($editableFrom)) {
            throw new AuthorizationException(__('Only the agent who handled a call can write its note, until a day after it ended.'));
        }

        /** @var array{body: string} $input */
        $input = $request->validate([
            'body' => ['required', 'string', 'max:'.CallNote::MAX_LENGTH],
        ]);

        $note = CallNote::query()->where('call_record_id', $call->id)->first()
            ?? new CallNote(['call_record_id' => $call->id, 'user_id' => $agent->id]);
        $created = ! $note->exists;
        $note->body = $input['body'];
        $note->save();

        $audit->record($created ? 'calls.note.written' : 'calls.note.changed', target: $call);

        return new JsonResponse(['saved_at' => $note->updated_at->toIso8601ZuluString()], headers: ['Cache-Control' => 'no-store']);
    }
}
