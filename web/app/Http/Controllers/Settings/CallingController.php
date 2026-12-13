<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Authorization\Permission;
use App\Http\Controllers\Controller;
use App\Models\CallQueue;
use App\Models\OutboundDialPrefix;
use App\Models\PhoneNumber;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Calling settings (ADR-0042): queues and their agents, where each phone
 * number rings, the default caller ID and the outbound destination
 * allow-list. Needs routing.manage. Phone numbers themselves are
 * provisioned by the platform; carrier routing is never shown.
 */
final class CallingController extends Controller
{
    public function index(): Response
    {
        $queues = CallQueue::query()->with('members:id')->orderBy('name')->get()->map(fn (CallQueue $queue): array => [
            'id' => $queue->id,
            'name' => $queue->name,
            'ring_timeout_seconds' => $queue->ring_timeout_seconds,
            'max_wait_seconds' => $queue->max_wait_seconds,
            'member_ids' => $queue->members->pluck('id')->sort()->values()->all(),
        ]);

        $agents = User::query()->with('roleAssignments')->orderBy('name')->get()
            ->filter(fn (User $user): bool => $user->hasPermission(Permission::CallsHandle))
            ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])
            ->values();

        $numbers = PhoneNumber::query()->orderBy('e164')->get()->map(fn (PhoneNumber $number): array => [
            'id' => $number->id,
            'e164' => $number->e164,
            'inbound_queue_id' => $number->inbound_queue_id,
            'is_default_caller_id' => $number->is_default_caller_id,
        ]);

        $prefixes = OutboundDialPrefix::query()->orderBy('prefix')->get()->map(fn (OutboundDialPrefix $prefix): array => [
            'id' => $prefix->id,
            'prefix' => $prefix->prefix,
        ]);

        return Inertia::render('settings/calling', [
            'queues' => $queues,
            'agents' => $agents,
            'numbers' => $numbers,
            'prefixes' => $prefixes,
        ]);
    }
}
