<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\ProvisionTenant;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshDatabaseAsOwner;
use Tests\TestCase;

/**
 * Proves isolation is enforced by PostgreSQL itself (ADR-0005): every query
 * here bypasses the Eloquent tenant scope and still sees only the bound
 * tenant's rows.
 */
final class RowLevelSecurityTest extends TestCase
{
    use RefreshDatabaseAsOwner;

    private Tenant $alpha;

    private Tenant $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $provision = $this->app->make(ProvisionTenant::class);
        $this->alpha = $provision('alpha', 'Alpha Contact Centre', 'alpha.alotempo.test');
        $this->beta = $provision('beta', 'Beta Contact Centre', 'beta.alotempo.test', 'tr');

        $tenants = $this->app->make(TenantContext::class);
        $tenants->run($this->alpha->id, fn () => User::factory()->create(['email' => 'agent@alpha.test']));
        $tenants->run($this->beta->id, fn () => User::factory()->create(['email' => 'agent@beta.test']));
    }

    public function test_the_application_role_cannot_bypass_row_level_security(): void
    {
        $role = DB::selectOne('SELECT current_user AS name, rolbypassrls, rolsuper FROM pg_roles WHERE rolname = current_user');

        $this->assertSame('alotempo_app', $role->name);
        $this->assertFalse($role->rolbypassrls);
        $this->assertFalse($role->rolsuper);
    }

    public function test_every_tenant_table_forces_row_level_security(): void
    {
        $tables = DB::select(<<<'SQL'
            SELECT c.relname, c.relrowsecurity, c.relforcerowsecurity
            FROM pg_class c
            JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE n.nspname = 'public' AND c.relkind = 'r'
              AND (c.relname = 'tenants' OR EXISTS (
                  SELECT 1 FROM information_schema.columns col
                  WHERE col.table_schema = 'public' AND col.table_name = c.relname AND col.column_name = 'tenant_id'))
              AND c.relname <> 'sessions'
        SQL);

        $this->assertNotEmpty($tables);
        foreach ($tables as $table) {
            $this->assertTrue($table->relrowsecurity, "{$table->relname} has row-level security off");
            $this->assertTrue($table->relforcerowsecurity, "{$table->relname} does not force row-level security");
        }
    }

    public function test_only_the_schema_owner_has_a_cross_tenant_read_policy(): void
    {
        $policies = DB::select("SELECT tablename, policyname, roles::text AS roles, cmd FROM pg_policies WHERE schemaname = 'public' AND policyname <> 'tenant_isolation' ORDER BY tablename");

        $this->assertSame(['agent_states', 'phone_numbers', 'tenant_domains', 'tenants', 'users'], array_column($policies, 'tablename'));
        foreach ($policies as $policy) {
            $this->assertSame('owner_read', $policy->policyname);
            $this->assertSame('SELECT', $policy->cmd);
            $this->assertStringNotContainsString('alotempo_app', $policy->roles);
            $this->assertStringNotContainsString('public', $policy->roles);
        }
    }

    public function test_without_a_bound_tenant_no_rows_are_visible(): void
    {
        $this->app->make(TenantContext::class)->forget();

        $this->assertSame(0, DB::table('tenants')->count());
        $this->assertSame(0, DB::table('tenant_domains')->count());
        $this->assertSame(0, DB::table('users')->count());
    }

    public function test_a_bound_tenant_sees_only_its_own_rows_even_without_the_eloquent_scope(): void
    {
        $this->app->make(TenantContext::class)->bind($this->alpha->id);

        $this->assertSame([$this->alpha->id], DB::table('tenants')->pluck('id')->all());
        $this->assertSame(['agent@alpha.test'], DB::table('users')->pluck('email')->all());
        $this->assertSame(['agent@alpha.test'], User::withoutGlobalScopes()->pluck('email')->all());
    }

    public function test_a_tenant_cannot_write_a_row_for_another_tenant(): void
    {
        $this->app->make(TenantContext::class)->bind($this->alpha->id);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('row-level security');

        DB::table('users')->insert([
            'id' => Str::uuid7()->toString(),
            'tenant_id' => $this->beta->id,
            'name' => 'Intruder',
            'email' => 'intruder@beta.test',
            'password' => 'not-a-real-hash',
            'locale' => 'en',
        ]);
    }

    public function test_a_tenant_cannot_move_its_rows_to_another_tenant(): void
    {
        $this->app->make(TenantContext::class)->bind($this->alpha->id);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('row-level security');

        DB::table('users')->update(['tenant_id' => $this->beta->id]);
    }

    public function test_updates_and_deletes_never_reach_another_tenant(): void
    {
        $tenants = $this->app->make(TenantContext::class);
        $tenants->bind($this->alpha->id);

        $this->assertSame(1, DB::table('users')->update(['name' => 'Renamed']));
        $this->assertSame(1, DB::table('users')->delete());

        $tenants->bind($this->beta->id);
        $this->assertSame(['agent@beta.test'], DB::table('users')->pluck('email')->all());
        $this->assertNotSame('Renamed', DB::table('users')->value('name'));
    }

    public function test_hostnames_resolve_only_for_active_tenants(): void
    {
        $tenants = $this->app->make(TenantContext::class);

        $this->assertSame($this->alpha->id, $tenants->resolveHost('ALPHA.alotempo.test'));
        $this->assertNull($tenants->resolveHost('unknown.alotempo.test'));

        $tenants->run($this->beta->id, fn () => $this->beta->update(['status' => 'suspended']));
        $this->assertNull($tenants->resolveHost('beta.alotempo.test'));
    }
}
