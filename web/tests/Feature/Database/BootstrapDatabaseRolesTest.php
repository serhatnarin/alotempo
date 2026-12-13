<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use Illuminate\Console\Command;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class BootstrapDatabaseRolesTest extends TestCase
{
    public function test_it_creates_roles_that_cannot_bypass_isolation_and_is_idempotent(): void
    {
        // Twice: every release runs it, so a second run must change nothing.
        $exitCodes = array_map(fn (): int => Artisan::call('db:bootstrap-roles', ['--without-iam' => true]), [1, 2]);
        $this->assertSame([Command::SUCCESS, Command::SUCCESS], $exitCodes);

        $roles = DB::connection('pgsql_admin')->select(
            "SELECT rolname, rolsuper, rolbypassrls, rolcreaterole, rolcreatedb, rolcanlogin FROM pg_roles WHERE rolname IN ('alotempo_owner', 'alotempo_app', 'alotempo_call_control') ORDER BY rolname"
        );

        $this->assertCount(3, $roles);
        foreach ($roles as $role) {
            $this->assertTrue($role->rolcanlogin, $role->rolname);
            $this->assertFalse($role->rolsuper, $role->rolname);
            $this->assertFalse($role->rolbypassrls, $role->rolname);
            $this->assertFalse($role->rolcreaterole, $role->rolname);
            $this->assertFalse($role->rolcreatedb, $role->rolname);
        }

        $this->assertSame('alotempo_owner', DB::connection('pgsql_admin')->scalar("SELECT nspowner::regrole::text FROM pg_namespace WHERE nspname = 'public'"));
    }

    public function test_it_never_restates_attributes_that_only_a_superuser_may_change(): void
    {
        // Regression: the RDS master is not a superuser, and since
        // PostgreSQL 16 restating SUPERUSER or BYPASSRLS on an existing role,
        // even to the same value, fails with "permission denied to alter role".
        Artisan::call('db:bootstrap-roles', ['--without-iam' => true]);

        $statements = [];
        DB::connection('pgsql_admin')->listen(function (QueryExecuted $query) use (&$statements): void {
            $statements[] = $query->sql;
        });
        $this->assertSame(Command::SUCCESS, Artisan::call('db:bootstrap-roles', ['--without-iam' => true]));

        $alters = array_values(array_filter($statements, fn (string $sql): bool => str_starts_with($sql, 'ALTER ROLE')));
        $this->assertCount(3, $alters);
        foreach ($alters as $sql) {
            $this->assertDoesNotMatchRegularExpression('/SUPERUSER|BYPASSRLS|CREATEROLE|CREATEDB/', $sql);
        }
    }

    public function test_it_refuses_a_role_that_could_escape_isolation(): void
    {
        Artisan::call('db:bootstrap-roles', ['--without-iam' => true]);
        $admin = DB::connection('pgsql_admin');
        $admin->statement('ALTER ROLE alotempo_app BYPASSRLS');

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('alotempo_app has a privileged attribute');
            Artisan::call('db:bootstrap-roles', ['--without-iam' => true]);
        } finally {
            $admin->statement('ALTER ROLE alotempo_app NOBYPASSRLS');
        }
    }

    public function test_the_master_keeps_no_membership_in_the_owner_role(): void
    {
        // Regression (ADR-0049): an earlier bootstrap left the master an
        // inheriting member of alotempo_owner; the next run must remove it,
        // and no run may leave one behind.
        Artisan::call('db:bootstrap-roles', ['--without-iam' => true]);
        $admin = DB::connection('pgsql_admin');
        $admin->statement('GRANT alotempo_owner TO CURRENT_USER');

        $exitCodes = array_map(fn (): int => Artisan::call('db:bootstrap-roles', ['--without-iam' => true]), [1, 2]);
        $this->assertSame([Command::SUCCESS, Command::SUCCESS], $exitCodes);

        $grants = $admin->select(<<<'SQL'
            SELECT m.grantor::regrole::text AS grantor FROM pg_auth_members m
            JOIN pg_roles r ON r.oid = m.roleid
            WHERE r.rolname = 'alotempo_owner' AND m.member = (SELECT oid FROM pg_roles WHERE rolname = current_user)
        SQL);
        $this->assertSame([], $grants);
        $this->assertSame('alotempo_owner', $admin->scalar("SELECT nspowner::regrole::text FROM pg_namespace WHERE nspname = 'public'"));
    }
}
