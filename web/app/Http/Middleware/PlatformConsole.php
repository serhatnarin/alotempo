<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\PlatformStaff;
use App\Platform\Saml\IdentityCenterSaml;
use Closure;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate for the platform console (ADR-0048): it exists only on its own host
 * and only once its Identity Center application is configured (404
 * otherwise, revealing nothing), uses the staff guard, and ends staff
 * sessions after the idle and absolute limits or when the staff member has
 * been disabled since signing in.
 */
final readonly class PlatformConsole
{
    public const string SIGNED_IN_AT = 'platform.signed_in_at';

    public const string LAST_SEEN_AT = 'platform.last_seen_at';

    public function __construct(
        private Config $config,
        private IdentityCenterSaml $saml,
        private AuthFactory $auth,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->saml->isConfigured() && $request->getHost() === $this->config->get('platform.console.host'), 404);

        $this->auth->shouldUse('staff');
        $guard = $this->auth->guard('staff');

        $staff = $guard->user();
        if ($staff instanceof PlatformStaff) {
            $now = now()->getTimestamp();
            $signedInAt = (int) $request->session()->get(self::SIGNED_IN_AT, 0);
            $lastSeenAt = (int) $request->session()->get(self::LAST_SEEN_AT, 0);
            $expired = $now - $signedInAt > 60 * (int) $this->config->get('platform.console.absolute_minutes')
                || $now - $lastSeenAt > 60 * (int) $this->config->get('platform.console.idle_minutes');

            if ($expired || ! $staff->isActive()) {
                $guard->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('console.signed-out');
            }

            $request->session()->put(self::LAST_SEEN_AT, $now);
        }

        return $next($request);
    }
}
