<?php

declare(strict_types=1);

namespace App\Audit;

use App\Tenancy\TenantContext;
use Illuminate\Database\ConnectionInterface;

/**
 * Recomputes a tenant's audit hash chain in the database (ADR-0037). Any
 * edited, removed, inserted or reordered event shows up as the first
 * sequence number where the chain breaks.
 */
final readonly class AuditChainVerifier
{
    public function __construct(
        private ConnectionInterface $connection,
        private TenantContext $tenants,
    ) {}

    /**
     * @return array{events: int, first_broken_sequence: int|null}
     */
    public function verify(string $tenantId): array
    {
        return $this->tenants->run($tenantId, function (): array {
            $row = $this->connection->selectOne('SELECT events, first_broken_sequence FROM audit_chain_status(?)', [$this->tenants->requireId()]);

            return [
                'events' => (int) $row->events,
                'first_broken_sequence' => $row->first_broken_sequence === null ? null : (int) $row->first_broken_sequence,
            ];
        });
    }
}
