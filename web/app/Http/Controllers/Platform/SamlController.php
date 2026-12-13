<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Http\Middleware\PlatformConsole;
use App\Models\PlatformStaff;
use App\Platform\PlatformAudit;
use App\Platform\Saml\IdentityCenterSaml;
use App\Platform\Saml\SamlRejected;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Staff sign-in to the platform console through IAM Identity Center
 * (ADR-0048). The pending request id travels in its own short-lived,
 * encrypted cookie limited to the assertion consumer path: Identity Center
 * posts the answer cross-site, where the Lax session cookie is not sent.
 */
final class SamlController
{
    public const string REQUEST_COOKIE = 'alotempo_saml_request';

    private const int REQUEST_MINUTES = 10;

    public function login(IdentityCenterSaml $saml): RedirectResponse
    {
        $start = $saml->startSignIn();

        return redirect()->away($start['url'])->withCookie(Cookie::make(
            self::REQUEST_COOKIE,
            $start['request_id'],
            self::REQUEST_MINUTES,
            '/saml/acs',
            null,
            true,
            true,
            false,
            'none',
        ));
    }

    public function acs(Request $request, IdentityCenterSaml $saml, PlatformAudit $audit): SymfonyResponse
    {
        $requestId = $request->cookie(self::REQUEST_COOKIE);
        $forget = Cookie::forget(self::REQUEST_COOKIE, '/saml/acs');

        try {
            if (! is_string($requestId) || $requestId === '') {
                throw new SamlRejected('no pending sign-in in this browser');
            }
            $identity = $saml->completeSignIn($request, $requestId);
        } catch (SamlRejected $rejected) {
            Log::warning('Platform console sign-in rejected.', ['reason' => $rejected->getMessage()]);
            $audit->record('platform.sign_in.rejected', null, context: ['reason' => 'invalid_response']);

            return $this->refused($forget);
        }

        $staff = PlatformStaff::query()->where('identity_center_user_id', $identity->userId)->first();
        if ($staff === null || ! $staff->isActive()) {
            $audit->record('platform.sign_in.refused', null, context: ['reason' => $staff === null ? 'not_allowed' : 'disabled']);

            return $this->refused($forget);
        }

        /** @var StatefulGuard $guard */
        $guard = Auth::guard('staff');
        $guard->login($staff);
        $request->session()->regenerate();
        $now = now()->getTimestamp();
        $request->session()->put(PlatformConsole::SIGNED_IN_AT, $now);
        $request->session()->put(PlatformConsole::LAST_SEEN_AT, $now);

        $staff->forceFill(['last_signed_in_at' => now(), 'display_name' => $identity->displayName ?? $staff->display_name])->save();
        $audit->record('platform.sign_in.succeeded', $staff);

        return redirect()->route('console.tenants')->withCookie($forget);
    }

    public function metadata(IdentityCenterSaml $saml): Response
    {
        return response($saml->metadata(), 200, ['Content-Type' => 'application/samlmetadata+xml']);
    }

    public function logout(Request $request, PlatformAudit $audit): RedirectResponse
    {
        /** @var StatefulGuard $guard */
        $guard = Auth::guard('staff');
        $staff = $guard->user();
        if ($staff instanceof PlatformStaff) {
            $audit->record('platform.sign_out', $staff);
        }
        $guard->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('console.signed-out');
    }

    public function signedOut(): \Inertia\Response
    {
        return Inertia::render('console/signed-out');
    }

    private function refused(SymfonyCookie $forget): SymfonyResponse
    {
        $response = Inertia::render('console/refused')->toResponse(request())->setStatusCode(403);
        $response->headers->setCookie($forget);

        return $response;
    }
}
