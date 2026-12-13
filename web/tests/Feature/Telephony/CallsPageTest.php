<?php

declare(strict_types=1);

namespace Tests\Feature\Telephony;

use App\Authorization\AssignRoles;
use App\Authorization\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Telephony\AgentAvailability;
use App\Telephony\AgentStatus;
use App\Telephony\PhoneNumberMask;
use App\Tenancy\ProvisionTenant;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\RefreshDatabaseAsOwner;
use Tests\TestCase;

/** Live agents and call history (ADR-0042, rulebook 04 masking). */
final class CallsPageTest extends TestCase
{
    use RefreshDatabaseAsOwner;

    private const string ALPHA = 'http://alpha.alotempo.test';

    private const string BETA = 'http://beta.alotempo.test';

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
        // Call records are written only by call control (the application
        // role may read them). To create fixtures inside the test's rolled-back
        // transaction, the application role may insert them for the length of
        // this test only; tearDown takes the grant back.
        DB::connection('pgsql_owner')->statement('GRANT INSERT ON call_records TO alotempo_app');
    }

    protected function tearDown(): void
    {
        DB::connection('pgsql_owner')->statement('REVOKE INSERT ON call_records FROM alotempo_app');
        parent::tearDown();
    }

    public function test_numbers_are_masked_the_same_way_as_on_the_desk(): void
    {
        $this->assertSame('+90 53******67', PhoneNumberMask::mask('+905321234567'));
        $this->assertSame('+44 20******67', PhoneNumberMask::mask('+442071234567'));
        $this->assertNull(PhoneNumberMask::mask('905321234567'));
        $this->assertNull(PhoneNumberMask::mask(null));
    }

    public function test_a_supervisor_sees_agents_now_and_every_call_with_full_numbers(): void
    {
        $supervisor = $this->member($this->alpha, Role::Supervisor, 'Selin');
        $agent = $this->member($this->alpha, Role::Agent, 'Ayşe');
        $this->tenants->run($this->alpha->id, fn () => $this->app->make(AgentAvailability::class)->set($agent, AgentStatus::Available));
        $this->record($this->alpha, $agent, answered: true);
        $this->record($this->alpha, null, answered: false);

        $this->actingAs($supervisor)->get(self::ALPHA.'/calls')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('calls')
                ->where('scope', 'tenant')
                ->where('agents.0.name', 'Ayşe')
                ->where('agents.0.status', 'available')
                ->where('agents.0.on_call', false)
                ->has('calls.data', 2)
                ->where('calls.data.0.from', '+905321234567')
                ->where('calls.data.1.agent', 'Ayşe')
                ->where('calls.data.1.answered', true)
                ->where('calls.data.1.talk_seconds', 95)
                ->missing('calls.data.0.carrier_route_set'));
    }

    public function test_an_agent_sees_only_their_own_calls_masked_and_no_live_view(): void
    {
        $agent = $this->member($this->alpha, Role::Agent, 'Ayşe');
        $other = $this->member($this->alpha, Role::Agent, 'Can');
        $this->record($this->alpha, $agent, answered: true);
        $this->record($this->alpha, $other, answered: true);

        $this->actingAs($agent)->get(self::ALPHA.'/calls')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('scope', 'own')
                ->where('agents', null)
                ->has('calls.data', 1)
                ->where('calls.data.0.agent', 'Ayşe')
                ->where('calls.data.0.from', '+90 53******67')
                ->where('calls.data.0.to', '+44 20******67'));
    }

    public function test_reporting_roles_see_every_call_but_masked(): void
    {
        $reader = $this->member($this->alpha, Role::ReadOnly);
        $this->record($this->alpha, null, answered: false);

        $this->actingAs($reader)->get(self::ALPHA.'/calls')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('scope', 'tenant')
                ->where('agents', null)
                ->where('calls.data.0.from', '+90 53******67'));
    }

    public function test_another_tenants_calls_and_agents_never_appear(): void
    {
        $supervisor = $this->member($this->alpha, Role::Supervisor);
        $foreignAgent = $this->member($this->beta, Role::Agent);
        $this->tenants->run($this->beta->id, fn () => $this->app->make(AgentAvailability::class)->set($foreignAgent, AgentStatus::Available));
        $this->record($this->beta, $foreignAgent, answered: true);

        $this->actingAs($supervisor)->get(self::ALPHA.'/calls')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('agents', 0)->has('calls.data', 0));
    }

    public function test_a_user_has_no_calls_page_on_another_tenants_host(): void
    {
        $this->actingAs($this->member($this->alpha, Role::Supervisor))->get(self::BETA.'/calls')->assertForbidden();
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get(self::ALPHA.'/calls')->assertRedirect(self::ALPHA.'/login');
    }

    private function record(Tenant $tenant, ?User $agent, bool $answered): void
    {
        static $offset = 0;
        $started = CarbonImmutable::parse('2026-12-13T08:00:00Z')->addMinutes($offset++);
        $this->tenants->run($tenant->id, fn () => DB::table('call_records')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenant->id,
            'direction' => 'inbound',
            'from_e164' => '+905321234567',
            'to_e164' => '+442071234567',
            'user_id' => $agent?->id,
            'started_at' => $started,
            'answered_at' => $answered ? $started->addSeconds(5) : null,
            'ended_at' => $started->addSeconds(100),
            'hangup_cause' => $answered ? 'NORMAL_CLEARING' : 'NO_ANSWER',
        ]));
    }

    private function member(Tenant $tenant, Role $role, string $name = 'Someone'): User
    {
        return $this->tenants->run($tenant->id, function () use ($role, $name): User {
            $user = User::factory()->create([
                'name' => $name,
                'two_factor_secret' => encrypt((new Google2FA)->generateSecretKey()),
                'two_factor_confirmed_at' => now(),
            ]);
            $this->app->make(AssignRoles::class)->sync($user, [$role], null);

            return $user;
        });
    }
}
