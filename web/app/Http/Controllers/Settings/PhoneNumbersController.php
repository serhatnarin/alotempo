<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Audit\AuditLog;
use App\Http\Controllers\Controller;
use App\Models\PhoneNumber;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Where a number rings and whether it is the default caller ID
 * (ADR-0042); needs routing.manage. The number and its carrier routing
 * are platform data and cannot be changed here.
 */
final class PhoneNumbersController extends Controller
{
    public function update(Request $request, PhoneNumber $number, ConnectionInterface $connection, AuditLog $audit): RedirectResponse
    {
        /** @var array{inbound_queue_id: string|null, is_default_caller_id: bool} $input */
        $input = $request->validate([
            'inbound_queue_id' => ['present', 'nullable', 'uuid', Rule::exists('call_queues', 'id')],
            'is_default_caller_id' => ['required', 'boolean'],
        ]);

        $before = $this->settings($number);
        $connection->transaction(function () use ($number, $input): void {
            if ($input['is_default_caller_id'] && ! $number->is_default_caller_id) {
                // One default per tenant (partial unique index): clear the old one first.
                PhoneNumber::query()->where('is_default_caller_id', true)->lockForUpdate()->get()
                    ->each(fn (PhoneNumber $previous) => $previous->forceFill(['is_default_caller_id' => false])->save());
            }
            $number->forceFill([
                'inbound_queue_id' => $input['inbound_queue_id'],
                'is_default_caller_id' => $input['is_default_caller_id'],
            ])->save();
        });

        $audit->record('routing.number.updated', target: $number, context: ['before' => $before, 'after' => $this->settings($number)]);

        return back()->with('status', __('Number saved.'));
    }

    /** @return array{inbound_queue_id: string|null, is_default_caller_id: bool} */
    private function settings(PhoneNumber $number): array
    {
        return [
            'inbound_queue_id' => $number->inbound_queue_id,
            'is_default_caller_id' => $number->is_default_caller_id,
        ];
    }
}
