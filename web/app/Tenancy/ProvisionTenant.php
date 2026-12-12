<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;

/**
 * Creates a tenant and its first hostname. The new id is bound before the
 * insert, so the row passes the tenant_isolation WITH CHECK policy as the
 * application role: provisioning needs no role that bypasses isolation.
 */
final readonly class ProvisionTenant
{
    public function __construct(
        private TenantContext $tenants,
        private ConnectionInterface $connection,
    ) {}

    public function __invoke(string $slug, string $name, string $host, string $defaultLocale = 'en'): Tenant
    {
        $tenantId = Str::uuid7()->toString();

        return $this->tenants->run($tenantId, fn (): Tenant => $this->connection->transaction(function () use ($tenantId, $slug, $name, $host, $defaultLocale): Tenant {
            $tenant = new Tenant(['slug' => $slug, 'name' => $name, 'default_locale' => $defaultLocale]);
            $tenant->id = $tenantId;
            $tenant->save();
            $tenant->domains()->create(['host' => $host]);

            return $tenant;
        }));
    }
}
