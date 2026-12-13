<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Database\RowLevelSecurity;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\DatabaseManager;

/**
 * Creates the schema-owner and application roles in a deployed database
 * (ADR-0005, ADR-0036). Runs as the RDS master user inside the migration
 * task, before migrations; idempotent, so every release may run it. Both
 * roles sign in only with IAM tokens (rds_iam), so neither has a password.
 */
#[Signature('db:bootstrap-roles {--connection=pgsql_admin : Connection with the RDS master user} {--without-iam : Outside RDS (development and CI), where the rds_iam role does not exist}')]
#[Description('Create the owner and application database roles (idempotent)')]
final class BootstrapDatabaseRolesCommand extends Command
{
    private const string OWNER = 'alotempo_owner';

    public function handle(DatabaseManager $databases): int
    {
        $connectionName = $this->option('connection');
        $db = $databases->connection(is_string($connectionName) ? $connectionName : 'pgsql_admin');
        $app = RowLevelSecurity::APPLICATION_ROLE;
        $owner = self::OWNER;

        $iam = $this->option('without-iam') !== true;

        $db->transaction(function () use ($db, $app, $owner, $iam): void {
            // Serialise concurrent runs; released at commit.
            $db->statement("SELECT pg_advisory_xact_lock(hashtext('alotempo:bootstrap-roles'))");

            foreach ([$owner, $app] as $role) {
                $exists = $db->scalar('SELECT 1 FROM pg_roles WHERE rolname = ?', [$role]);
                if ($exists === null) {
                    $db->statement("CREATE ROLE {$role} LOGIN");
                }
            }

            $db->statement("ALTER ROLE {$owner} LOGIN NOSUPERUSER NOCREATEROLE NOCREATEDB NOBYPASSRLS");
            $db->statement("ALTER ROLE {$app} LOGIN NOSUPERUSER NOCREATEROLE NOCREATEDB NOBYPASSRLS");
            if ($iam) {
                $db->statement("GRANT rds_iam TO {$owner}, {$app}");
            }

            // The master user must be a member of the owner role to hand it
            // the schema (RDS master is not a true superuser).
            $db->statement("GRANT {$owner} TO CURRENT_USER");

            $database = $db->getDatabaseName();
            $db->statement("REVOKE ALL ON DATABASE \"{$database}\" FROM PUBLIC");
            $db->statement("GRANT CONNECT, TEMPORARY ON DATABASE \"{$database}\" TO {$owner}, {$app}");
            $db->statement('REVOKE CREATE ON SCHEMA public FROM PUBLIC');
            $db->statement("ALTER SCHEMA public OWNER TO {$owner}");
            $db->statement("GRANT USAGE ON SCHEMA public TO {$app}");
        });

        $this->components->info('Database roles are in place.');

        return self::SUCCESS;
    }
}
