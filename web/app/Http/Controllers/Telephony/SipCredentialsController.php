<?php

declare(strict_types=1);

namespace App\Http\Controllers\Telephony;

use App\Audit\AuditLog;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Telephony\SipCredentials;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Short-lived SIP credentials for the agent desktop (ADR-0041). */
final class SipCredentialsController extends Controller
{
    public function store(Request $request, SipCredentials $credentials, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $credentials->available()) {
            return response()->json([
                'type' => 'about:blank',
                'title' => __('Browser calling is not available yet.'),
                'status' => 503,
            ], 503, ['Content-Type' => 'application/problem+json', 'Cache-Control' => 'no-store']);
        }

        $issued = $credentials->issue($user, CarbonImmutable::now());
        $audit->record('telephony.sip_credentials.issued', target: $user, context: [
            'expires_at' => $issued->expiresAt->toIso8601ZuluString(),
        ]);

        return response()->json([
            'username' => $issued->username,
            'password' => $issued->password,
            'identity' => $issued->identity,
            'websocket_url' => $issued->websocketUrl,
            'expires_at' => $issued->expiresAt->toIso8601ZuluString(),
        ], 201, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }
}
