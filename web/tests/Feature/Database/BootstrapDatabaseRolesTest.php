<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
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
}
