<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Binds the tenant that owns the request's hostname (tenant subdomain or a
 * verified custom domain, ADR-0019) and unbinds it when the request ends,
 * so a reused worker or connection never carries one tenant into the next
 * request. Unknown or inactive hosts get 404, which reveals nothing about
 * which tenants exist.
 */
final class IdentifyTenant
{
    public function __construct(private readonly TenantContext $tenants) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = $this->tenants->resolveHost($request->getHost());
        abort_if($tenantId === null, 404);

        $this->tenants->bind($tenantId);

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->tenants->forget();
    }
}
