<?php

declare(strict_types=1);

namespace Tests\Feature\Telephony;

use App\Authorization\AssignRoles;
use App\Authorization\Role;
use App\Models\AgentState;
use App\Models\CallQueue;
use App\Models\PhoneNumber;
use App\Models\Tenant;
use App\Models\User;
use App\Telephony\AgentAvailability;
use App\Telephony\AgentStatus;
use App\Tenancy\ProvisionTenant;
use App\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\RefreshDatabaseAsOwner;
use Tests\TestCase;

/** Routing data, agent availability and the call-control grants (ADR-0042). */
final class CallRoutingDataTest extends TestCase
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
        $this->beta = $provision('beta', 'Beta Çağrı Merkezi', 'beta.alotempo.test', 'tr');
        $this->tenants = $this->app->make(TenantContext::class);
    }

    public function test_an_agent_sets_their_availability(): void
    {
        $agent = $this->member($this->alpha, Role::Agent);

        $this->actingAs($agent)->putJson(self::ALPHA.'/telephony/agent-status', ['status' => 'available'])
            ->assertOk()
            ->assertJsonPath('status', 'available')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($agent)->putJson(self::ALPHA.'/telephony/agent-status', ['status' => 'break'])
            ->assertOk()
            ->assertJsonPath('status', 'break');
        $this->actingAs($agent)->putJson(self::ALPHA.'/telephony/agent-status', ['status' => 'on-call'])
            ->assertUnprocessable();

        $state = $this->tenants->run($this->alpha->id, fn () => AgentState::query()->findOrFail($agent->id));
        $this->assertSame(AgentStatus::Break, $state->status);
    }

    public function test_users_who_may_not_handle_calls_cannot_become_available(): void
    {
        $analyst = $this->member($this->alpha, Role::QualityAnalyst);

        $this->actingAs($analyst)->putJson(self::ALPHA.'/telephony/agent-status', ['status' => 'available'])
            ->assertForbidden();

        $this->expectException(AuthorizationException::class);
        $this->tenants->run($this->alpha->id, fn () => $this->app->make(AgentAvailability::class)->set($analyst, AgentStatus::Available));
    }

    public function test_losing_the_agent_role_leaves_every_queue_and_goes_offline(): void
    {
        $agent = $this->member($this->alpha, Role::Agent);
        $availability = $this->app->make(AgentAvailability::class);

        $this->tenants->run($this->alpha->id, function () use ($agent, $availability): void {
            $queue = CallQueue::query()->create(['name' => 'Sales']);
            $availability->joinQueue($agent, $queue->id);
            $availability->set($agent, AgentStatus::Available);
            $this->assertSame(1, $queue->members()->count());

            $this->app->make(AssignRoles::class)->sync($agent, [Role::ReadOnly], null);

            $this->assertSame(0, $queue->members()->count());
            $this->assertSame(AgentStatus::Offline, AgentState::query()->findOrFail($agent->id)->status);
        });
    }

    public function test_only_call_handlers_can_join_a_queue(): void
    {
        $analyst = $this->member($this->alpha, Role::QualityAnalyst);

        $this->expectException(AuthorizationException::class);
        $this->tenants->run($this->alpha->id, function () use ($analyst): void {
            $queue = CallQueue::query()->create(['name' => 'Support']);
            $this->app->make(AgentAvailability::class)->joinQueue($analyst, $queue->id);
        });
    }

    public function test_a_queue_member_must_belong_to_the_same_tenant(): void
    {
        $betaAgent = $this->member($this->beta, Role::Agent);
        $queue = $this->tenants->run($this->alpha->id, fn () => CallQueue::query()->create(['name' => 'Sales']));

        // Even with the right tenant bound for the insert, the composite key
        // refuses a user of another tenant.
        $this->expectException(QueryException::class);
        $this->tenants->run($this->alpha->id, fn () => DB::table('call_queue_members')->insert([
            'queue_id' => $queue->id,
            'user_id' => $betaAgent->id,
        ]));
    }

    public function test_a_number_cannot_route_to_another_tenants_queue(): void
    {
        $betaQueue = $this->tenants->run($this->beta->id, fn () => CallQueue::query()->create(['name' => 'Destek']));

        $this->expectException(QueryException::class);
        $this->tenants->run($this->alpha->id, fn () => PhoneNumber::query()->create([
            'e164' => '+441632960001',
            'carrier_route_set' => 100,
            'inbound_queue_id' => $betaQueue->id,
        ]));
    }

    public function test_numbers_are_e164_and_belong_to_one_tenant_only(): void
    {
        $this->tenants->run($this->alpha->id, fn () => PhoneNumber::query()->create([
            'e164' => '+441632960002', 'carrier_route_set' => 100,
        ]));

        foreach (['+0441632960003', '441632960003', '+44 1632 960003'] as $invalid) {
            $this->assertInsertFails($this->alpha, ['e164' => $invalid, 'carrier_route_set' => 100]);
        }
        $this->assertInsertFails($this->alpha, ['e164' => '+441632960004', 'carrier_route_set' => 7]);
        $this->assertInsertFails($this->beta, ['e164' => '+441632960002', 'carrier_route_set' => 100]);
    }

    public function test_deleting_a_queue_keeps_the_number_but_clears_its_route(): void
    {
        $this->tenants->run($this->alpha->id, function (): void {
            $queue = CallQueue::query()->create(['name' => 'Sales']);
            $number = PhoneNumber::query()->create([
                'e164' => '+441632960005', 'carrier_route_set' => 100, 'inbound_queue_id' => $queue->id,
            ]);

            $queue->delete();

            $number->refresh();
            $this->assertNull($number->inbound_queue_id);
            $this->assertSame($this->alpha->id, $number->tenant_id);
        });
    }

    public function test_a_tenant_has_at_most_one_default_caller_id(): void
    {
        $this->tenants->run($this->alpha->id, fn () => PhoneNumber::query()->create([
            'e164' => '+441632960006', 'carrier_route_set' => 100, 'is_default_caller_id' => true,
        ]));

        $this->assertInsertFails($this->alpha, ['e164' => '+441632960007', 'carrier_route_set' => 100, 'is_default_caller_id' => true]);
    }

    public function test_the_web_application_cannot_write_call_records(): void
    {
        $this->assertFalse($this->privilege('alotempo_app', 'call_records', 'INSERT'));
        $this->assertFalse($this->privilege('alotempo_app', 'call_records', 'UPDATE'));
        $this->assertTrue($this->privilege('alotempo_app', 'call_records', 'SELECT'));
    }

    public function test_call_control_has_only_the_privileges_it_needs(): void
    {
        $role = 'alotempo_call_control';

        $flags = DB::selectOne('SELECT rolbypassrls, rolsuper FROM pg_roles WHERE rolname = ?', [$role]);
        $this->assertFalse($flags->rolbypassrls);
        $this->assertFalse($flags->rolsuper);

        foreach (['call_queues', 'call_queue_members', 'phone_numbers', 'outbound_dial_prefixes'] as $table) {
            $this->assertTrue($this->privilege($role, $table, 'SELECT'), $table);
            foreach (['INSERT', 'UPDATE', 'DELETE'] as $write) {
                $this->assertFalse($this->privilege($role, $table, $write), "{$table} {$write}");
            }
        }
        foreach (['users', 'tenants', 'tenant_domains', 'role_assignments', 'audit_events', 'sessions'] as $table) {
            $this->assertFalse($this->privilege($role, $table, 'SELECT'), $table);
        }

        $this->assertTrue($this->columnPrivilege($role, 'agent_states', 'active_call_id', 'UPDATE'));
        $this->assertTrue($this->columnPrivilege($role, 'agent_states', 'last_call_ended_at', 'UPDATE'));
        $this->assertTrue($this->columnPrivilege($role, 'agent_states', 'reserved_by', 'UPDATE'));
        $this->assertTrue($this->privilege($role, 'call_control_instances', 'INSERT'));
        $this->assertFalse($this->privilege('alotempo_app', 'call_control_instances', 'SELECT'));
        $this->assertFalse($this->columnPrivilege($role, 'agent_states', 'status', 'UPDATE'));
        $this->assertFalse($this->columnPrivilege($role, 'agent_states', 'tenant_id', 'UPDATE'));
        $this->assertFalse($this->privilege($role, 'agent_states', 'INSERT'));

        $this->assertTrue($this->privilege($role, 'call_records', 'INSERT'));
        $this->assertTrue($this->columnPrivilege($role, 'call_records', 'ended_at', 'UPDATE'));
        $this->assertFalse($this->columnPrivilege($role, 'call_records', 'tenant_id', 'UPDATE'));
        $this->assertFalse($this->columnPrivilege($role, 'call_records', 'from_e164', 'UPDATE'));
        $this->assertFalse($this->privilege($role, 'call_records', 'DELETE'));
    }

    public function test_only_call_control_may_resolve_tenants_for_numbers_and_agents(): void
    {
        foreach (['tenant_routing_for_number(text)', 'tenant_id_for_agent(uuid)', 'tenants_with_orphaned_reservations(interval)'] as $function) {
            $this->assertTrue($this->executes('alotempo_call_control', $function), $function);
            $this->assertFalse($this->executes('alotempo_app', $function), $function);
            $this->assertFalse($this->executes('public', $function), $function);
        }
    }

    private function privilege(string $role, string $table, string $privilege): bool
    {
        return (bool) DB::scalar('SELECT has_table_privilege(?, ?, ?)', [$role, $table, $privilege]);
    }

    private function columnPrivilege(string $role, string $table, string $column, string $privilege): bool
    {
        return (bool) DB::scalar('SELECT has_column_privilege(?, ?, ?, ?)', [$role, $table, $column, $privilege]);
    }

    private function executes(string $role, string $function): bool
    {
        // PUBLIC is not a role name has_function_privilege accepts; check the ACL.
        if ($role === 'public') {
            return (bool) DB::scalar(
                "SELECT EXISTS (SELECT 1 FROM pg_proc p, aclexplode(coalesce(p.proacl, acldefault('f', p.proowner))) a WHERE p.oid = ?::regprocedure AND a.grantee = 0 AND a.privilege_type = 'EXECUTE')",
                [$function],
            );
        }

        return (bool) DB::scalar('SELECT has_function_privilege(?, ?, ?)', [$role, $function, 'EXECUTE']);
    }

    /** @param  array<string, mixed>  $attributes */
    private function assertInsertFails(Tenant $tenant, array $attributes): void
    {
        $failed = false;
        try {
            // A savepoint keeps the test transaction usable after the error.
            DB::transaction(fn () => $this->tenants->run($tenant->id, fn () => DB::table('phone_numbers')->insert(
                ['id' => Str::uuid7()->toString(), ...$attributes],
            )));
        } catch (QueryException) {
            $failed = true;
        }
        $this->assertTrue($failed, 'Insert should have failed: '.json_encode($attributes));
    }

    private function member(Tenant $tenant, Role $role): User
    {
        return $this->tenants->run($tenant->id, function () use ($role): User {
            $user = User::factory()->create([
                'two_factor_secret' => encrypt((new Google2FA)->generateSecretKey()),
                'two_factor_confirmed_at' => now(),
            ]);
            $this->app->make(AssignRoles::class)->sync($user, [$role], null);

            return $user;
        });
    }
}
