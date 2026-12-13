<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Audit\AuditChainVerifier;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('audit:verify {tenant : Tenant id}')]
#[Description("Verify a tenant's audit log hash chain")]
final class VerifyAuditChainCommand extends Command
{
    public function handle(AuditChainVerifier $verifier): int
    {
        $tenantId = (string) $this->argument('tenant');
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $tenantId) !== 1) {
            $this->components->error('The tenant must be given as its lower-case UUID.');

            return self::INVALID;
        }

        $result = $verifier->verify($tenantId);

        if ($result['first_broken_sequence'] !== null) {
            $this->components->error("Audit chain broken at event {$result['first_broken_sequence']} of {$result['events']}.");

            return self::FAILURE;
        }

        $this->components->info("Audit chain intact ({$result['events']} events).");

        return self::SUCCESS;
    }
}
