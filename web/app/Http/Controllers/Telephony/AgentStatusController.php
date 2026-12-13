<?php

declare(strict_types=1);

namespace App\Http\Controllers\Telephony;

use App\Models\User;
use App\Telephony\AgentAvailability;
use App\Telephony\AgentStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The agent desktop's availability switch (ADR-0042): available, break or
 * offline. Call control offers calls only to available agents.
 */
final class AgentStatusController
{
    public function update(Request $request, AgentAvailability $availability): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::enum(AgentStatus::class)],
        ]);

        $agent = $request->user();
        assert($agent instanceof User);
        $state = $availability->set($agent, AgentStatus::from($validated['status']));

        return new JsonResponse([
            'status' => $state->status->value,
            'changed_at' => $state->status_changed_at->toIso8601ZuluString(),
        ], headers: ['Cache-Control' => 'no-store']);
    }
}
