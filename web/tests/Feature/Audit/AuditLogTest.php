<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Audit\AuditChainVerifier;
use App\Audit\AuditLog;
use App\Models\AuditEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\ProvisionTenant;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Tests\Concerns\RefreshDatabaseAsOwner;
use Tests\TestCase;

/** The audit log is tenant-isolated, append-only and tamper-evident (ADR-0037). */
final class AuditLogTest extends TestCase
{
    use RefreshDatabaseAsOwner;

    private const string ALPHA = 'http://alpha.alotempo.test';

    private Tenant $alpha;

    private Tenant $beta;

    private TenantContext $tenants;

    protected function setUp(): void
    {
        parent::setUp();

        $provision = $this->app->make(ProvisionTenant::class);
        $this->alpha = $provision('alpha', 'Alpha Contact Centre', 'alpha.alotempo.test');
        $this->beta = $provision('beta', 'Beta Contact Centre', 'beta.alotempo.test');
        $this->tenants = $this->app->make(TenantContext::class);
    }

    public function test_events_are_numbered_and_chained_per_tenant(): void
    {
        $this->tenants->run($this->alpha->id, function (): void {
            $audit = $this->app->make(AuditLog::class);
            $audit->record('test.first');
            $audit->record('test.second', context: ['note' => 'çağrı']);
        });
        $this->tenants->run($this->beta->id, fn () => $this->app->make(AuditLog::class)->record('test.first'));

        $alphaEvents = $this->tenants->run($this->alpha->id, fn () => AuditEvent::query()->orderBy('sequence')->get());
        $this->assertSame([1, 2], $alphaEvents->pluck('sequence')->all());
        $this->assertSame(['test.first', 'test.second'], $alphaEvents->pluck('action')->all());

        $verifier = $this->app->make(AuditChainVerifier::class);
        $this->assertSame(['events' => 2, 'first_broken_sequence' => null], $verifier->verify($this->alpha->id));
        $this->assertSame(['events' => 1, 'first_broken_sequence' => null], $verifier->verify($this->beta->id));
    }

    public function test_a_tenant_sees_only_its_own_events_even_without_the_eloquent_scope(): void
    {
        $this->tenants->run($this->alpha->id, fn () => $this->app->make(AuditLog::class)->record('test.alpha_only'));

        $seenByBeta = $this->tenants->run($this->beta->id, fn () => DB::scalar('SELECT count(*) FROM audit_events'));
        $this->assertSame(0, $seenByBeta);

        $status = $this->tenants->run($this->beta->id, fn () => DB::selectOne('SELECT events FROM audit_chain_status(?)', [$this->alpha->id]));
        $this->assertSame(0, $status->events);
    }

    public function test_the_application_cannot_change_or_delete_events(): void
    {
        $event = $this->tenants->run($this->alpha->id, fn () => $this->app->make(AuditLog::class)->record('test.kept'));

        $this->tenants->run($this->alpha->id, function () use ($event): void {
            foreach (['UPDATE audit_events SET action = \'test.changed\'', 'DELETE FROM audit_events'] as $sql) {
                try {
                    // A savepoint, so the refused statement does not abort the test transaction.
                    DB::transaction(fn () => DB::statement($sql.' WHERE id = ?', [$event->id]));
                    $this->fail("Statement was allowed: {$sql}");
                } catch (QueryException $e) {
                    $this->assertStringContainsString('permission denied', $e->getMessage());
                }
            }
        });

        $this->expectException(LogicException::class);
        $event->delete();
    }

    public function test_not_even_the_schema_owner_can_change_events(): void
    {
        $owner = DB::connection('pgsql_owner');

        // The owner cannot see the test's uncommitted rows, so it proves the
        // rule in its own rolled-back transaction: write through the chain,
        // then try to change the row it just wrote.
        $owner->beginTransaction();
        try {
            $tenant = (string) Str::uuid7();
            $owner->select('SELECT set_config(?, ?, true)', ['app.tenant_id', $tenant]);
            $owner->insert("INSERT INTO tenants (id, slug, name) VALUES (?, 'owner-check', 'Owner Check')", [$tenant]);
            $owner->insert("INSERT INTO audit_events (id, tenant_id, actor_type, action, hash) VALUES (gen_random_uuid(), ?, 'system', 'test.owner', '\\x00')", [$tenant]);
            $this->expectException(QueryException::class);
            $this->expectExceptionMessage('append-only');
            $owner->update("UPDATE audit_events SET action = 'test.changed' WHERE action = 'test.owner'");
        } finally {
            $owner->rollBack();
        }
    }

    public function test_tampering_is_detected(): void
    {
        $admin = DB::connection('pgsql_admin');
        $admin->beginTransaction();
        try {
            $admin->select('SELECT set_config(?, ?, true)', ['app.tenant_id', $this->beta->id]);
            $tenant = $admin->scalar("INSERT INTO tenants (id, slug, name) VALUES (gen_random_uuid(), 'tamper', 'Tamper Test') RETURNING id");
            $admin->select('SELECT set_config(?, ?, true)', ['app.tenant_id', $tenant]);
            foreach (['test.one', 'test.two', 'test.three'] as $action) {
                $admin->insert("INSERT INTO audit_events (id, tenant_id, actor_type, action, hash) VALUES (gen_random_uuid(), ?, 'system', ?, '\\x00')", [$tenant, $action]);
            }
            $this->assertNull($admin->selectOne('SELECT first_broken_sequence FROM audit_chain_status(?)', [$tenant])->first_broken_sequence);

            // A superuser switching triggers off is the only way to edit a
            // row; the chain still exposes it.
            $admin->statement('SET LOCAL session_replication_role = replica');
            $admin->update("UPDATE audit_events SET context = '{\"edited\": true}' WHERE tenant_id = ? AND sequence = 2", [$tenant]);
            $this->assertSame(2, $admin->selectOne('SELECT first_broken_sequence FROM audit_chain_status(?)', [$tenant])->first_broken_sequence);

            $admin->delete('DELETE FROM audit_events WHERE tenant_id = ? AND sequence = 2', [$tenant]);
            $this->assertSame(3, $admin->selectOne('SELECT first_broken_sequence FROM audit_chain_status(?)', [$tenant])->first_broken_sequence);
        } finally {
            $admin->rollBack();
        }
    }

    public function test_sign_in_events_are_recorded_without_typed_addresses(): void
    {
        $user = $this->tenants->run($this->alpha->id, fn (): User => User::factory()->create(['email' => 'agent@alpha.test']));

        $this->post(self::ALPHA.'/login', ['email' => 'nobody@alpha.test', 'password' => 'wrong-password']);
        $this->post(self::ALPHA.'/login', ['email' => 'agent@alpha.test', 'password' => 'wrong-password']);
        $this->post(self::ALPHA.'/login', ['email' => 'agent@alpha.test', 'password' => 'password'])->assertRedirect();

        $events = $this->tenants->run($this->alpha->id, fn () => AuditEvent::query()->orderBy('sequence')->get());
        $this->assertSame(['auth.sign_in.failed', 'auth.sign_in.failed', 'auth.sign_in.succeeded'], $events->pluck('action')->all());

        [$unknown, $wrongPassword, $success] = $events->all();
        $this->assertNull($unknown->target_id);
        $this->assertSame('system', $unknown->actor_type);
        $this->assertSame($user->id, $wrongPassword->target_id);
        $this->assertNull($wrongPassword->actor_id);
        $this->assertSame($user->id, $success->actor_id);
        $this->assertSame('127.0.0.1', $success->getAttribute('ip'));
        $this->assertNotNull($success->getAttribute('request_id'));
        $this->assertStringNotContainsString('nobody@alpha.test', (string) json_encode($events->toArray()));

        $this->assertSame(0, Artisan::call('audit:verify', ['tenant' => $this->alpha->id]));
    }

    public function test_every_response_carries_a_request_id(): void
    {
        $this->get(self::ALPHA.'/login')->assertHeader('X-Request-Id');
    }
}
