<?php

declare(strict_types=1);

namespace App\Http\Controllers\Telephony;

use App\Models\AgentState;
use App\Models\User;
use App\Telephony\AgentStatus;
use App\Telephony\SipCredentials;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The agent desk: availability switch and browser phone (ADR-0041,
 * ADR-0042). Credentials are fetched by the page itself, never rendered
 * into the HTML.
 */
final class DeskController
{
    public function show(Request $request, SipCredentials $credentials): Response
    {
        $agent = $request->user();
        assert($agent instanceof User);

        $state = AgentState::query()->find($agent->id);
        $status = $state === null ? AgentStatus::Offline : $state->status;

        return Inertia::render('desk', [
            'status' => $status->value,
            'callingAvailable' => $credentials->available(),
        ]);
    }
}
