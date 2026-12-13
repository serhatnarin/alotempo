<?php

declare(strict_types=1);

namespace Tests\Feature\Telephony;

use App\Authorization\AssignRoles;
use App\Authorization\Role;
use App\Models\AuditEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Telephony\SipCredentials;
use App\Tenancy\ProvisionTenant;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\RefreshDatabaseAsOwner;
use Tests\TestCase;

/** Expiring SIP credentials for the agent desktop (ADR-0041). */
final class SipCredentialsTest extends TestCase
{
    use RefreshDatabaseAsOwner;

    private const string ALPHA = 'http://alpha.alotempo.test';

    private const string BETA = 'http://beta.alotempo.test';

    /**
     * Shared with media/tests/test_edge.py, which checks the same vector
     * against the algorithm Kamailio verifies: both sides must agree.
     */
    private const string VECTOR_SIGNING_MATERIAL = 'alotempo-test-vector-secret-0123456789';

    private const string VECTOR_USERNAME = '1797200000:0194a3b2-7c1d-7e00-8000-000000000001';

    private const string VECTOR_SIGNATURE = 'gqu2vyMBGdjX5qaX4rd5Xi042NHp5SZf+mEZ7hEHYmM=';

    private Tenant $alpha;

    private TenantContext $tenants;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configure(str_repeat('s', 48));

        $provision = $this->app->make(ProvisionTenant::class);
        $this->alpha = $provision('alpha', 'Alpha Contact Centre', 'alpha.alotempo.test');
        $provision('beta', 'Beta Çağrı Merkezi', 'beta.alotempo.test', 'tr');
        $this->tenants = $this->app->make(TenantContext::class);
    }

    public function test_the_signature_matches_the_shared_test_vector(): void
    {
        $this->assertSame(self::VECTOR_SIGNATURE, SipCredentials::sign(self::VECTOR_SIGNING_MATERIAL, self::VECTOR_USERNAME));
    }

    public function test_an_agent_gets_expiring_credentials_bound_to_their_own_identity(): void
    {
        CarbonImmutable::setTestNow('2026-12-13T08:00:00Z');
        $agent = $this->member(Role::Agent);

        $response = $this->actingAs($agent)->postJson(self::ALPHA.'/telephony/sip-credentials')
            ->assertCreated()
            ->assertHeader('Cache-Control', 'no-store, private');

        $expiry = CarbonImmutable::parse('2026-12-13T16:00:00Z');
        $username = $expiry->getTimestamp().':'.$agent->id;
        $response->assertExactJson([
            'username' => $username,
            'password' => base64_encode(hash_hmac('sha256', $username, str_repeat('s', 48), true)),
            'identity' => 'sip:'.$agent->id.'@sip.staging.alotempo.com',
            'websocket_url' => 'wss://sip.staging.alotempo.com',
            'expires_at' => '2026-12-13T16:00:00Z',
        ]);

        $event = $this->tenants->run($this->alpha->id, fn () => AuditEvent::query()
            ->where('action', 'telephony.sip_credentials.issued')->sole());
        $this->assertSame($agent->id, $event->actor_id);
        $this->assertSame(['expires_at' => '2026-12-13T16:00:00Z'], $event->context);
        $this->assertStringNotContainsString($response->json('password'), json_encode($event->context, JSON_THROW_ON_ERROR));
    }

    public function test_people_who_do_not_handle_calls_get_no_credentials(): void
    {
        $this->actingAs($this->member(Role::Billing))
            ->postJson(self::ALPHA.'/telephony/sip-credentials')
            ->assertForbidden();
    }

    public function test_credentials_are_not_issued_on_another_tenants_host(): void
    {
        $agent = $this->member(Role::Agent);

        // The agent holds no role in Beta, so Beta grants nothing.
        $this->actingAs($agent)->postJson(self::BETA.'/telephony/sip-credentials')
            ->assertForbidden()
            ->assertJsonMissingPath('password');
    }

    public function test_guests_get_no_credentials(): void
    {
        $this->postJson(self::ALPHA.'/telephony/sip-credentials')->assertUnauthorized();
    }

    public function test_without_a_strong_secret_browser_calling_is_unavailable(): void
    {
        $this->configure('too-short');
        $agent = $this->member(Role::Agent);

        $this->actingAs($agent)->postJson(self::ALPHA.'/telephony/sip-credentials')
            ->assertStatus(503)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonMissingPath('password');
    }

    private function configure(string $secret): void
    {
        config([
            'telephony.sip.secret' => $secret,
            'telephony.sip.domain' => 'sip.staging.alotempo.com',
            'telephony.sip.websocket_url' => 'wss://sip.staging.alotempo.com',
            'telephony.sip.lifetime_seconds' => 28800,
        ]);
        $this->app->forgetInstance(SipCredentials::class);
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
