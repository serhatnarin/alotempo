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
 * none has a password; after the first run the master user does too
 * (ADR-0049).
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

            $database = $db->getDatabaseName();
            $db->statement("REVOKE ALL ON DATABASE \"{$database}\" FROM PUBLIC");
            $db->statement("GRANT CONNECT, TEMPORARY ON DATABASE \"{$database}\" TO {$owner}, {$app}");
            $db->statement("GRANT CONNECT ON DATABASE \"{$database}\" TO {$callControl}");

            // The schema belongs to the owner role. Handing it over needs the
            // master to be able to SET ROLE to the owner, but only for this
            // transaction and without inheriting its rights: the owner is a
            // member of rds_iam, and RDS refuses password sign-in to any
            // user that is (even indirectly), which would lock the master
            // out of every later release.
            $db->statement("GRANT {$owner} TO CURRENT_USER WITH INHERIT FALSE, SET TRUE");
            $schemaOwner = $db->scalar("SELECT nspowner::regrole::text FROM pg_namespace WHERE nspname = 'public'");
            if ($schemaOwner !== $owner) {
                $db->statement("ALTER SCHEMA public OWNER TO {$owner}");
            }
            $db->statement("SET LOCAL ROLE {$owner}");
            $db->statement('REVOKE CREATE ON SCHEMA public FROM PUBLIC');
            $db->statement("GRANT USAGE ON SCHEMA public TO {$app}, {$callControl}");
            $db->statement('RESET ROLE');
            $db->statement("REVOKE {$owner} FROM CURRENT_USER GRANTED BY CURRENT_USER");

            // Creating a role makes its creator an irrevocable member of it
            // (PostgreSQL 16+, without superuser), so through the owner the
            // master is now a member of rds_iam and RDS accepts only IAM
            // tokens for it. Make that explicit rather than incidental.
            if ($iam) {
                $db->statement('GRANT rds_iam TO CURRENT_USER');
            }
        });

        $this->components->info('Database roles are in place.');
        if ($iam && $db->getConfig('iam_auth') !== true) {
            $this->components->warn('The master user now signs in only with IAM tokens: set database_admin_sign_in = "iam" for this environment (ADR-0049).');
        }

        return self::SUCCESS;
    }
}
