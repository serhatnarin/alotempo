<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Audit\AuditLog;
use App\Http\Controllers\Controller;
use App\Models\OutboundDialPrefix;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The outbound destination allow-list (rulebook 03 toll-fraud control,
 * ADR-0042); needs routing.manage. No prefixes means no outbound calls.
 */
final class DialPrefixesController extends Controller
{
    public function store(Request $request, AuditLog $audit): RedirectResponse
    {
        /** @var array{prefix: string} $input */
        $input = $request->validate([
            'prefix' => [
                'required', 'string', 'regex:/^\+[1-9][0-9]{0,6}$/',
                Rule::unique('outbound_dial_prefixes', 'prefix'),
            ],
        ], ['prefix.regex' => __('Enter a country or area code starting with +, for example +90.')]);

        $prefix = OutboundDialPrefix::query()->create(['prefix' => $input['prefix']]);
        $audit->record('routing.dial_prefix.added', target: $prefix, context: ['prefix' => $prefix->prefix]);

        return back()->with('status', __('Destination allowed.'));
    }

    public function destroy(OutboundDialPrefix $prefix, AuditLog $audit): RedirectResponse
    {
        $audit->record('routing.dial_prefix.removed', target: $prefix, context: ['prefix' => $prefix->prefix]);
        $prefix->delete();

        return back()->with('status', __('Destination removed.'));
    }
}
