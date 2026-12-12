<?php

declare(strict_types=1);

namespace App\Tenancy;

use Illuminate\Database\ConnectionInterface;
use LogicException;

/**
 * The tenant the current request or job acts for (ADR-0005).
 *
 * Binding a tenant writes it into the database session setting that the
 * row-level security policies read, so the database itself limits every
 * query to that tenant. The application-level scope in BelongsToTenant is
 * the second layer, never the only one.
 */
final class TenantContext
{
    private const string SETTING = 'app.tenant_id';

    private ?string $tenantId = null;

    public function __construct(private readonly ConnectionInterface $connection) {}

    public function bind(string $tenantId): void
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $tenantId) !== 1) {
            throw new LogicException('A tenant id must be a lower-case UUID.');
        }

        $this->connection->select('SELECT set_config(?, ?, false)', [self::SETTING, $tenantId]);
        $this->tenantId = $tenantId;
    }

    public function forget(): void
    {
        $this->connection->select('SELECT set_config(?, ?, false)', [self::SETTING, '']);
        $this->tenantId = null;
    }

    public function id(): ?string
    {
        return $this->tenantId;
    }

    public function requireId(): string
    {
        return $this->tenantId ?? throw new LogicException('No tenant is bound to this request.');
    }

    /**
     * Runs a callback as a tenant and restores the previous binding after it,
     * for queued jobs and console commands that act for one tenant.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function run(string $tenantId, callable $callback): mixed
    {
        $previous = $this->tenantId;
        $this->bind($tenantId);

        try {
            return $callback();
        } finally {
            $previous === null ? $this->forget() : $this->bind($previous);
        }
    }

    /** Finds the active tenant that owns a hostname, before any tenant is bound. */
    public function resolveHost(string $host): ?string
    {
        $row = $this->connection->selectOne('SELECT tenant_id_for_host(?) AS tenant_id', [strtolower($host)]);

        return is_object($row) && is_string($row->tenant_id) ? $row->tenant_id : null;
    }
}
