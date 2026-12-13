<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Database\RowLevelSecurity;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\DatabaseManager;
use RuntimeException;

/**
 * Creates the schema-owner, application and call-control roles in a
 * deployed database (ADR-0005, ADR-0036, ADR-0042). Runs as the RDS master
 * user inside the migration task, before migrations; idempotent, so every
 * release may run it. All roles sign in only with IAM tokens (rds_iam), so
 * none has a password.
 */
#[Signature('db:bootstrap-roles {--connection=pgsql_admin : Connection with the RDS master user} {--without-iam : Outside RDS (development and CI), where the rds_iam role does not exist}')]
#[Description('Create the owner, application and call-control database roles (idempotent)')]
final class BootstrapDatabaseRolesCommand extends Command
{
    private const string OWNER = 'alotempo_owner';

    public function handle(DatabaseManager $databases): int
    {
        $connectionName = $this->option('connection');
        $db = $databases->connection(is_string($connectionName) ? $connectionName : 'pgsql_admin');
        $app = RowLevelSecurity::APPLICATION_ROLE;
        $callControl = RowLevelSecurity::CALL_CONTROL_ROLE;
        $owner = self::OWNER;

        $iam = $this->option('without-iam') !== true;

        $db->transaction(function () use ($db, $app, $callControl, $owner, $iam): void {
            // Serialise concurrent runs; released at commit.
            $db->statement("SELECT pg_advisory_xact_lock(hashtext('alotempo:bootstrap-roles'))");

            // New roles get the PostgreSQL defaults (no superuser, no role or
            // database creation, no row-level-security bypass). Existing
            // roles are not altered on those attributes: since PostgreSQL 16
            // only a superuser may even restate SUPERUSER or BYPASSRLS, and
            // the RDS master is not one. Instead every run verifies them and
            // refuses to continue if any role could escape isolation.
            foreach ([$owner, $app, $callControl] as $role) {
                $exists = $db->scalar('SELECT 1 FROM pg_roles WHERE rolname = ?', [$role]);
                if ($exists === null) {
                    $db->statement("CREATE ROLE {$role} LOGIN NOSUPERUSER NOCREATEROLE NOCREATEDB NOBYPASSRLS");
                } else {
                    $db->statement("ALTER ROLE {$role} LOGIN");
                }

                $privileged = $db->scalar(
                    'SELECT rolsuper OR rolcreaterole OR rolcreatedb OR rolbypassrls FROM pg_roles WHERE rolname = ?',
                    [$role],
                );
                if ($privileged !== false) {
                    throw new RuntimeException("Database role {$role} has a privileged attribute; it must have none.");
                }
            }

            if ($iam) {
                $db->statement("GRANT rds_iam TO {$owner}, {$app}, {$callControl}");
            }

            // The master user must be a member of the owner role to hand it
            // the schema (RDS master is not a true superuser).
            $db->statement("GRANT {$owner} TO CURRENT_USER");

            $database = $db->getDatabaseName();
            $db->statement("REVOKE ALL ON DATABASE \"{$database}\" FROM PUBLIC");
            $db->statement("GRANT CONNECT, TEMPORARY ON DATABASE \"{$database}\" TO {$owner}, {$app}");
            $db->statement("GRANT CONNECT ON DATABASE \"{$database}\" TO {$callControl}");
            $db->statement('REVOKE CREATE ON SCHEMA public FROM PUBLIC');
            $db->statement("ALTER SCHEMA public OWNER TO {$owner}");
            $db->statement("GRANT USAGE ON SCHEMA public TO {$app}, {$callControl}");
        });

        $this->components->info('Database roles are in place.');

        return self::SUCCESS;
    }
}
