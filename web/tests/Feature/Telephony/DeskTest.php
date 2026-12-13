<?php

declare(strict_types=1);

namespace Tests\Feature\Telephony;

use App\Authorization\AssignRoles;
use App\Authorization\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Telephony\AgentAvailability;
use App\Telephony\AgentStatus;
use App\Telephony\SipCredentials;
use App\Tenancy\ProvisionTenant;
use App\Tenancy\TenantContext;
use Inertia\Testing\AssertableInertia;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\RefreshDatabaseAsOwner;
use Tests\TestCase;

/** The agent desk page (ADR-0041, ADR-0042). */
final class DeskTest extends TestCase
{
    use RefreshDatabaseAsOwner;

    private const string ALPHA = 'http://alpha.alotempo.test';

    private const string BETA = 'http://beta.alotempo.test';

    private Tenant $alpha;

    private TenantContext $tenants;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'telephony.sip.secret' => str_repeat('s', 48),
            'telephony.sip.domain' => 'sip.staging.alotempo.com',
            'telephony.sip.websocket_url' => 'wss://sip.staging.alotempo.com',
            'telephony.sip.lifetime_seconds' => 28800,
        ]);
        $this->app->forgetInstance(SipCredentials::class);

        $provision = $this->app->make(ProvisionTenant::class);
        $this->alpha = $provision('alpha', 'Alpha Contact Centre', 'alpha.alotempo.test');
        $provision('beta', 'Beta Çağrı Merkezi', 'beta.alotempo.test', 'tr');
        $this->tenants = $this->app->make(TenantContext::class);
    }

    public function test_an_agent_sees_their_desk_offline_by_default(): void
    {
        $this->actingAs($this->member(Role::Agent))->get(self::ALPHA.'/desk')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('desk')
                ->where('status', 'offline')
                ->where('callingAvailable', true)
                ->missing('password')
                ->missing('username'));
    }

    public function test_the_desk_shows_the_agents_current_status(): void
    {
        $agent = $this->member(Role::Agent);
        $this->tenants->run($this->alpha->id, fn () => $this->app->make(AgentAvailability::class)->set($agent, AgentStatus::Break));

        $this->actingAs($agent)->get(self::ALPHA.'/desk')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('status', 'break'));
    }

    public function test_the_desk_says_when_browser_calling_is_not_configured(): void
    {
        config(['telephony.sip.secret' => 'too-short']);
        $this->app->forgetInstance(SipCredentials::class);

        $this->actingAs($this->member(Role::Agent))->get(self::ALPHA.'/desk')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('callingAvailable', false));
    }

    public function test_people_who_do_not_handle_calls_have_no_desk(): void
    {
        $this->actingAs($this->member(Role::Billing))->get(self::ALPHA.'/desk')->assertForbidden();
    }

    public function test_an_agent_has_no_desk_on_another_tenants_host(): void
    {
        $this->actingAs($this->member(Role::Agent))->get(self::BETA.'/desk')->assertForbidden();
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get(self::ALPHA.'/desk')->assertRedirect(self::ALPHA.'/login');
    }

    private function member(Role $role): User
    {
        return $this->tenants->run($this->alpha->id, function () use ($role): User {
            $user = User::factory()->create([
                'two_factor_secret' => encrypt((new Google2FA)->generateSecretKey()),
                'two_factor_confirmed_at' => now(),
            ]);
            $this->app->make(AssignRoles::class)->sync($user, [$role], null);

            return $user;
        });
    }
}
