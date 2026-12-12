<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks Turkish or English (rulebook 10): the signed-in user's choice, else
 * the tenant's default, else the browser's preference.
 */
final class SetLocale
{
    public const array SUPPORTED = ['en', 'tr'];

    public function __construct(private readonly TenantContext $tenants) {}

    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale($this->resolve($request));

        return $next($request);
    }

    private function resolve(Request $request): string
    {
        $user = $request->user();
        if ($user instanceof User && in_array($user->locale, self::SUPPORTED, true)) {
            return $user->locale;
        }

        $tenantId = $this->tenants->id();
        $tenantLocale = $tenantId === null ? null : Tenant::query()->whereKey($tenantId)->value('default_locale');
        if (is_string($tenantLocale) && in_array($tenantLocale, self::SUPPORTED, true)) {
            return $tenantLocale;
        }

        return $request->getPreferredLanguage(self::SUPPORTED) ?? 'en';
    }
}
