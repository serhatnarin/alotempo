<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Multi-factor authentication is mandatory (rulebook 03): a signed-in user
 * without confirmed two-factor authentication can reach only the page that
 * sets it up.
 */
final class RequireTwoFactorAuthentication
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->two_factor_confirmed_at === null) {
            return $request->expectsJson()
                ? response()->json(['message' => __('Two-factor authentication must be set up first.')], 403)
                : redirect()->route('security.two-factor');
        }

        return $next($request);
    }
}
