<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;
use InvalidArgumentException;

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
        private Config $config,
    ) {}

    public function __invoke(string $slug, string $name, string $host, string $defaultLocale = 'en'): Tenant
    {
        // The platform console's host never belongs to a tenant (ADR-0048).
        if (strcasecmp($host, (string) $this->config->get('platform.console.host')) === 0) {
            throw new InvalidArgumentException('The platform console host cannot be a tenant host.');
        }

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
